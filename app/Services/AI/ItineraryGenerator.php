<?php

namespace App\Services\AI;

use App\Services\AI\Providers\AiProvider;
use App\Services\AI\Providers\GeminiProvider;
use App\Services\AI\Providers\GroqProvider;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Demande un programme de voyage à l'IA. Plusieurs services gratuits se relaient (AI_PROVIDERS) :
 * quand l'un est saturé, à court de quota ou mal configuré, le suivant prend la main.
 */
class ItineraryGenerator
{
    /** Au-delà, on n'entame plus de nouvel essai : le navigateur ou l'hébergeur couperait la requête. */
    private const MAX_SECONDS = 90;

    /** @return AiProvider[] Services configurés, dans l'ordre de préférence. */
    public function providers(): array
    {
        $known = ['groq' => new GroqProvider(), 'gemini' => new GeminiProvider()];

        return collect(config('services.ai.providers', []))
            ->map(fn ($name) => $known[$name] ?? null)
            ->filter(fn (?AiProvider $provider) => $provider?->isConfigured())
            ->values()
            ->all();
    }

    public function suggest(array $context): array
    {
        $providers = $this->providers();

        if ($providers === []) {
            throw new RuntimeException('L’assistant IA n’est pas encore configuré sur ce site.', 503);
        }

        $prompt = $this->buildPrompt($context);
        $needed = $this->expectedTokens($context);
        $fits = fn (AiProvider $provider) => ($provider->outputBudget($prompt) ?? PHP_INT_MAX) >= $needed;

        // Long voyage : les services dont le quota couperait la réponse passent en dernier recours.
        $providers = collect($providers)->sortBy(fn ($provider) => $fits($provider) ? 0 : 1)->values();
        $startedAt = microtime(true);
        $statuses = [];

        foreach ($providers as $provider) {
            $text = $fits($provider)
                ? $prompt
                : $prompt . "\n\nRéponse courte obligatoire : 1 activité par jour, \"description\" à null.";

            foreach ($provider->models() as $model) {
                if ($statuses && microtime(true) - $startedAt > self::MAX_SECONDS) {
                    break 2;
                }

                try {
                    $answer = $provider->ask($model, $text);
                } catch (ConnectionException $exception) {
                    Log::warning('IA : pas de réponse', ['provider' => $provider->name(), 'model' => $model, 'error' => $exception->getMessage()]);
                    $statuses[] = 504;
                    continue;
                }

                $data = json_decode($answer['text'] ?? '', true);
                if (is_array($data) && is_array($data['stays'] ?? null)) {
                    return $data;
                }

                $statuses[] = $answer['text'] === null ? $answer['status'] : 502;
                Log::warning('IA : réponse inexploitable', ['provider' => $provider->name(), 'model' => $model, 'status' => $answer['status'], 'error' => $answer['error']]);

                // Clé refusée : inutile d'essayer les autres modèles de ce service.
                if (in_array($answer['status'], [401, 403], true) || str_contains((string) $answer['error'], 'API_KEY_INVALID')) {
                    break;
                }
            }
        }

        if (in_array(429, $statuses, true)) {
            throw new RuntimeException('L’IA gratuite est très demandée en ce moment. Réessayez dans une minute.', 503);
        }

        throw new RuntimeException('L’IA n’a pas pu répondre. Réessayez dans quelques instants.', 502);
    }

    /** Longueur probable de la réponse : réflexion, séjours, puis environ 3 activités par jour. */
    private function expectedTokens(array $context): int
    {
        $days = (int) Carbon::parse($context['start_date'])->diffInDays(Carbon::parse($context['end_date'])) + 1;

        return 900 + $days * 330;
    }

    private function buildPrompt(array $context): string
    {
        return 'Tu es un assistant de planification de voyages. Réponds uniquement avec un JSON valide, sans markdown.

Le champ "mode" du voyage indique ce que tu dois faire :
- "voyage_complet" : aucun séjour n’a encore de contenu. Construis tout le voyage entre start_date et end_date.
- "completer" : des séjours existent mais certaines nuits ("free_periods") n’ont pas encore de logement. Propose des activités pour les séjours existants ET crée de nouveaux séjours dans free_periods.
- "activites_seulement" : toutes les nuits sont couvertes. Propose des activités pour les séjours existants.

Règles pour les séjours :
- Un séjour = un endroit où l’on dort. Dès que le lieu de la nuit change, crée un nouveau séjour.
- Si la demande vise une seule destination (ex. « une semaine à Rome »), un seul séjour couvre toute la période.
- Si la demande évoque un road trip, un circuit, plusieurs villes, un nombre de villes ou « visiter le pays », découpe la période en plusieurs séjours réalistes (en général 2 à 5 nuits par étape, trajets raisonnables), dans un ordre géographique logique depuis "origin" si elle est connue. Respecte le nombre de villes demandé et les villes citées.
- Les séjours s’enchaînent : departure_date d’un séjour = arrival_date du suivant. Le premier nouveau séjour commence au début de la période libre, le dernier finit à sa fin.
- Séjour existant avec "replaceable": false : ne le modifie jamais, réutilise son "id" pour lui ajouter des activités.
- Séjour existant avec "replaceable": true : il est encore vide. S’il correspond déjà à la demande (une ville précise et un seul lieu voulu), garde-le en renvoyant son "id". Si la demande implique plusieurs lieux, ou s’il désigne un pays ou une région trop large (ex. « Kazakhstan »), REMPLACE-le : ne renvoie pas son id et crée à la place de nouveaux séjours (villes précises) couvrant exactement ses dates.
- Un nouveau séjour a "id": null.
- Pour chaque nouveau séjour, donne location_name sous la forme « Ville, Pays », des coordonnées latitude/longitude précises du centre-ville, accommodation_type (type de logement conseillé et quartier) et accommodation_cost : estimation du coût TOTAL du logement pour tout le groupe ("travelers" personnes) sur toutes les nuits du séjour, en euros.
- Pour un séjour existant gardé dont accommodation_cost_known vaut false, tu peux aussi proposer accommodation_cost et accommodation_type.
- transport_from_previous décrit le trajet depuis l’étape précédente (null pour le premier séjour) : mode parmi car, train, flight, bus, ferry ; duration_minutes ; cost = coût total estimé pour le groupe en euros.

Règles pour les activités :
- Activités réalistes, variées et situées dans la ville du séjour, en tenant compte des centres d’intérêt.
- Ne propose JAMAIS une activité déjà prévue ("existing_activities", tous jours confondus), même reformulée : « Canyon de Charyn » et « Randonnée au canyon de Charyn » sont la même sortie. Un même lieu n’apparaît qu’une fois dans tout le voyage, et jamais deux fois le même jour.
- Si un jour a déjà des activités, complète seulement les moments libres de ce jour.
- Au maximum 3 activités par jour. Le jour d’un changement d’étape, reste léger (le trajet prend du temps).
- description : une phrase courte (15 mots au maximum).
- price = estimation du prix PAR PERSONNE en euros (0 si gratuit, null si inconnu). Ne prétends pas connaître les horaires, prix ou disponibilités exacts.
- source_url doit être null sauf si tu es certain de l’URL officielle.
- period parmi : matin, midi, apres_midi, soir, nuit. category parmi : transport, hebergement, camping, repas, visite, loisir, autre.
- Ne crée rien pour une date hors du séjour concerné.

Réponse attendue :
{"stays":[{"id":null,"location_name":"Ville, Pays","latitude":0.0,"longitude":0.0,"arrival_date":"YYYY-MM-DD","departure_date":"YYYY-MM-DD","accommodation_type":"...","accommodation_cost":0,"transport_from_previous":{"mode":"train","duration_minutes":120,"cost":0},"days":[{"date":"YYYY-MM-DD","activities":[{"title":"...","description":"...","period":"matin","category":"visite","price":null,"location_name":"...","source_url":null}]}]}]}

Voyage :
' . json_encode($context, JSON_UNESCAPED_UNICODE);
    }
}
