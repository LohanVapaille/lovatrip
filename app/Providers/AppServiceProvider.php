<?php

namespace App\Providers;

use App\Models\Trip;
use App\Policies\TripPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Vite::prefetch(concurrency: 3);

        // En production, tous les liens générés (e-mails, redirections Stripe, partage) sont en HTTPS.
        if ($this->app->isProduction()) {
            \Illuminate\Support\Facades\URL::forceScheme('https');
        }

        Gate::policy(Trip::class, TripPolicy::class);

        RateLimiter::for('ai-itinerary', function (Request $request) {
            $user = $request->user();
            $identity = $user?->getAuthIdentifier() ?? $request->ip();

            $premium = (bool) $user?->hasPremiumAccess();
            $daily = (int) config($premium ? 'services.ai.premium_daily_limit' : 'services.ai.free_daily_limit');
            $refuse = fn (string $message) => fn ($request, array $headers) => response()->json(['message' => $message], 429, $headers);

            return [
                Limit::perMinute((int) config('services.ai.rate_limit_per_minute'))
                    ->by('ai-minute:' . $identity)
                    ->response($refuse('Trop d’essais rapprochés. Réessayez dans une minute.')),
                // Seules les générations réussies sont décomptées du quota du jour.
                Limit::perDay($daily)
                    ->by('ai-day:' . $identity)
                    ->after(fn ($response) => $response->isSuccessful())
                    ->response($refuse("Limite du jour atteinte ({$daily} par jour). Revenez demain" . ($premium ? '.' : ' ou passez à l’offre Premium.'))),
            ];
        });
    }
}