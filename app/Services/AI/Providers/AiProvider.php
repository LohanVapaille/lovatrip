<?php

namespace App\Services\AI\Providers;

interface AiProvider
{
    public function name(): string;

    /** Vrai si une clé d'API est renseignée. */
    public function isConfigured(): bool;

    /** @return string[] Modèles à essayer, dans l'ordre. */
    public function models(): array;

    /** Place disponible pour la réponse (en tokens) avec ce prompt, null si aucune limite gênante. */
    public function outputBudget(string $prompt): ?int;

    /**
     * Envoie le prompt et attend un JSON en retour.
     *
     * @return array{status: int, text: ?string, error: ?string}
     *
     * @throws \Illuminate\Http\Client\ConnectionException
     */
    public function ask(string $model, string $prompt): array;
}
