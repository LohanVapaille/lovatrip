<?php

namespace Tests\Feature;

use App\Models\Trip;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AIProvidersTest extends TestCase
{
    use RefreshDatabase;

    private const GROQ = 'api.groq.com/*';
    private const GEMINI = 'generativelanguage.googleapis.com/*';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.groq.api_key' => 'groq-test',
            'services.groq.models' => ['openai/gpt-oss-120b'],
            'services.gemini.api_key' => 'gemini-test',
            'services.gemini.fallback_models' => [],
        ]);
    }

    private function generate(int $days = 4, ?User $user = null)
    {
        $user ??= User::factory()->create();
        $trip = Trip::create(['title' => 'Rome', 'start_date' => '2027-05-01', 'end_date' => now()->parse('2027-05-01')->addDays($days - 1)->toDateString(), 'user_id' => $user->id]);

        return $this->actingAs($user)->postJson(route('trips.ai-itinerary.generate', $trip), ['interests' => 'musées']);
    }

    private function plan(): string
    {
        return json_encode(['stays' => [['id' => null, 'location_name' => 'Rome, Italie', 'latitude' => 41.9, 'longitude' => 12.5, 'arrival_date' => '2027-05-01', 'departure_date' => '2027-05-04', 'days' => []]]]);
    }

    private function groqAnswer()
    {
        return Http::response(['choices' => [['message' => ['content' => $this->plan()]]]]);
    }

    private function geminiAnswer()
    {
        return Http::response(['candidates' => [['content' => ['parts' => [['text' => $this->plan()]]]]]]);
    }

    public function test_groq_answers_first(): void
    {
        Http::fake([self::GROQ => $this->groqAnswer(), self::GEMINI => $this->geminiAnswer()]);

        $this->generate()->assertOk()->assertJsonPath('stays.0.location_name', 'Rome, Italie');

        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer groq-test')
            && $request['response_format'] === ['type' => 'json_object']
            && $request['max_completion_tokens'] < 8000);
    }

    public function test_gemini_takes_over_when_groq_is_out_of_quota(): void
    {
        Http::fake([self::GROQ => Http::response(['error' => []], 429), self::GEMINI => $this->geminiAnswer()]);

        $this->generate()->assertOk()->assertJsonCount(1, 'stays');
    }

    public function test_long_trips_go_to_the_provider_with_enough_room(): void
    {
        Http::fake([self::GROQ => $this->groqAnswer(), self::GEMINI => $this->geminiAnswer()]);

        $this->generate(30)->assertOk();

        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'googleapis'));
    }

    public function test_the_example_key_is_not_used(): void
    {
        config(['services.groq.api_key' => null, 'services.gemini.api_key' => '***']);
        Http::fake();

        $this->generate()->assertStatus(503)->assertJsonPath('message', 'L’assistant IA n’est pas encore configuré sur ce site.');
        Http::assertNothingSent();
    }

    public function test_failures_do_not_use_the_daily_quota(): void
    {
        config(['services.ai.free_daily_limit' => 1]);
        $user = User::factory()->create();
        $busy = true;
        Http::fake(function () use (&$busy) {
            return $busy ? Http::response([], 429) : $this->groqAnswer();
        });

        $this->generate(4, $user)->assertStatus(503);
        $this->generate(4, $user)->assertStatus(503);
        $busy = false;
        $this->generate(4, $user)->assertOk();
        $this->generate(4, $user)->assertStatus(429)->assertJsonPath('message', 'Limite du jour atteinte (1 par jour). Revenez demain ou passez à l’offre Premium.');
    }
}
