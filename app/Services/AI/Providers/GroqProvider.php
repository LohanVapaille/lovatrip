<?php

namespace App\Services\AI\Providers;

use Illuminate\Support\Facades\Http;

/** Groq (console.groq.com) : offre gratuite sans carte bancaire. À ne pas confondre avec Grok (xAI), payant. */
class GroqProvider implements AiProvider
{
    public function name(): string
    {
        return 'groq';
    }

    public function isConfigured(): bool
    {
        return trim((string) config('services.groq.api_key'), '* ') !== '';
    }

    public function models(): array
    {
        return config('services.groq.models', []);
    }

    /** L'offre gratuite limite les tokens par minute, prompt et réponse réunis. */
    public function outputBudget(string $prompt): ?int
    {
        $promptTokens = (int) ceil(mb_strlen($prompt) / 3.3);

        return max(500, (int) config('services.groq.tokens_per_minute', 8000) - $promptTokens - 200);
    }

    public function ask(string $model, string $prompt): array
    {
        $response = Http::timeout((int) config('services.groq.timeout', 30))
            ->withToken(config('services.groq.api_key'))
            ->post('https://api.groq.com/openai/v1/chat/completions', [
                'model' => $model,
                'messages' => [['role' => 'user', 'content' => $prompt]],
                'temperature' => 0.4,
                'max_completion_tokens' => min(32000, $this->outputBudget($prompt)),
                'response_format' => ['type' => 'json_object'],
                'reasoning_effort' => 'low',
                'include_reasoning' => false,
            ]);

        return [
            'status' => $response->status(),
            'text' => $response->successful() ? (string) $response->json('choices.0.message.content') : null,
            'error' => $response->successful() ? null : mb_substr($response->body(), 0, 300),
        ];
    }
}
