<?php

namespace App\Services\AI\Providers;

use Illuminate\Support\Facades\Http;

class GeminiProvider implements AiProvider
{
    public function name(): string
    {
        return 'gemini';
    }

    public function isConfigured(): bool
    {
        // « *** » est la valeur d'exemple du .env.example, pas une clé.
        return trim((string) config('services.gemini.api_key'), '* ') !== '';
    }

    public function models(): array
    {
        return array_values(array_unique(array_filter([
            config('services.gemini.model'),
            ...config('services.gemini.fallback_models', []),
        ])));
    }

    public function outputBudget(string $prompt): ?int
    {
        return null;
    }

    public function ask(string $model, string $prompt): array
    {
        // Clé en en-tête : elle n'apparaît pas dans les messages d'erreur ni les logs.
        $response = Http::timeout((int) config('services.gemini.timeout', 50))
            ->withHeaders(['x-goog-api-key' => config('services.gemini.api_key')])
            ->post('https://generativelanguage.googleapis.com/v1beta/models/' . urlencode($model) . ':generateContent', [
                'contents' => [['parts' => [['text' => $prompt]]]],
                'generationConfig' => [
                    'temperature' => 0.4,
                    'responseMimeType' => 'application/json',
                    // Peu de réflexion : la tâche est surtout de la rédaction, et la réponse arrive bien plus vite.
                    'thinkingConfig' => ['thinkingLevel' => 'low'],
                ],
            ]);

        return [
            'status' => $response->status(),
            'text' => $response->successful()
                ? collect($response->json('candidates.0.content.parts', []))
                    ->reject(fn ($part) => $part['thought'] ?? false)
                    ->pluck('text')
                    ->implode('')
                : null,
            'error' => $response->successful() ? null : mb_substr($response->body(), 0, 300),
        ];
    }
}
