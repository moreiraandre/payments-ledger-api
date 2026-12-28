<?php

namespace App\Providers;

use App\Models\PersonalAccessToken;
use App\Models\Tenant;
use App\Outbox\EventPublisher;
use App\Outbox\LaravelEventPublisher;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;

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
        Sanctum::usePersonalAccessTokenModel(PersonalAccessToken::class);

        // Um contador por API key, com o limite do plano. Roda sempre depois de `auth:sanctum`.
        RateLimiter::for('api-key', function (Request $request): Limit {
            $tenant = Tenant::current($request);

            return Limit::perMinute($tenant->plan->requestsPerMinute())->by($tenant->currentAccessToken()->id);
        });
    }
}
