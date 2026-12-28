<?php

namespace App\Providers;

use App\Http\Middleware\AuthenticateApiKey;
use App\Models\ApiKey;
use App\Outbox\EventPublisher;
use App\Outbox\LaravelEventPublisher;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(EventPublisher::class, LaravelEventPublisher::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Um contador por API key, com o limite do plano. Roda sempre depois de `AuthenticateApiKey`.
        RateLimiter::for('api-key', function (Request $request): Limit {
            /** @var ApiKey $apiKey */
            $apiKey = $request->attributes->get(AuthenticateApiKey::ATTRIBUTE);

            return Limit::perMinute($apiKey->plan->requestsPerMinute())->by($apiKey->id);
        });
    }
}
