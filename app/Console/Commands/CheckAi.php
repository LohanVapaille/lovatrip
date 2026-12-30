<?php

namespace App\Console\Commands;

use App\Services\AI\ItineraryGenerator;
use Illuminate\Console\Command;
use Throwable;

class CheckAi extends Command
{
    protected $signature = 'ai:check';

    protected $description = 'Vérifie que les services IA configurés dans le .env répondent';

    public function handle(ItineraryGenerator $generator): int
    {
        $providers = $generator->providers();

        if ($providers === []) {
            $this->error('Aucune clé IA. Renseignez GROQ_API_KEY (gratuit : https://console.groq.com/keys) dans le .env, puis lancez php artisan config:clear.');

            return self::FAILURE;
        }

        $working = 0;
        foreach ($providers as $provider) {
            foreach ($provider->models() as $model) {
                try {
                    $answer = $provider->ask($model, 'Réponds uniquement avec ce JSON : {"ok":true}');
                    $ok = is_array(json_decode($answer['text'] ?? '', true));
                    $detail = $answer['error'] ?? ($ok ? 'réponse correcte' : 'réponse illisible');
                } catch (Throwable $exception) {
                    [$ok, $detail] = [false, $exception->getMessage()];
                }
                $working += (int) $ok;
                $this->line(($ok ? '<info>OK</info>     ' : '<error>ÉCHEC</error>  ') . "{$provider->name()} · {$model} : {$detail}");
            }
        }

        return $working ? self::SUCCESS : self::FAILURE;
    }
}
