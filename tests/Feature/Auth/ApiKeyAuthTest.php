<?php

use App\Enums\ApiPlan;
use App\Models\ApiKey;
use App\Models\Charge;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

/** @return list<array{string, string}> rotas da API (método, URI com ids fictícios) */
function apiRoutes(): array
{
    return array_values(collect(Route::getRoutes()->getRoutes())
        ->filter(fn (RoutingRoute $route): bool => Str::startsWith($route->uri(), ['charges', 'webhook-', 'pix']))
        ->reject(fn (RoutingRoute $route): bool => $route->uri() === 'pix/callback')
        ->map(fn (RoutingRoute $route): array => [$route->methods()[0], '/'.preg_replace('/\{\w+\}/', (string) Str::uuid7(), $route->uri())])
        ->all());
}

it('requires an API key on every API route', function () {
    $routes = apiRoutes();
    expect($routes)->not->toBeEmpty();

    foreach ($routes as [$method, $uri]) {
        $this->json($method, $uri)
            ->assertUnauthorized()
            ->assertHeader('WWW-Authenticate', 'Bearer')
            ->assertJsonPath('error.code', 'unauthenticated');
    }
});

it('rejects an unknown key, the stored hash and a revoked key', function () {
    $apiKey = $this->withApiKey();

    $this->withToken('sk_unknown')->getJson('/charges')->assertUnauthorized();
    $this->withToken($apiKey->key_hash)->getJson('/charges')->assertUnauthorized();

    $this->withApiKey()->update(['revoked_at' => now()]);
    $this->getJson('/charges')->assertUnauthorized();
});

it('does not reveal whether a resource exists to unauthenticated callers', function () {
    $charge = Charge::factory()->create();

    $this->getJson("/charges/{$charge->id}")->assertUnauthorized();
    $this->getJson('/charges/'.Str::uuid7())->assertUnauthorized();
});

it('keeps health checks and the Pix callback public', function () {
    $this->getJson('/up')->assertOk();
    $this->postJson('/pix/callback')->assertUnprocessable();
});

it('shows the key once on creation and stores only its hash', function () {
    expect(Artisan::call('api-key:create', ['client' => 'Loja', '--plan' => 'pro']))->toBe(0);
    preg_match('/sk_[0-9a-f]{64}/', Artisan::output(), $matches);
    $plainText = $matches[0];
    $apiKey = ApiKey::query()->sole();

    expect($apiKey->plan)->toBe(ApiPlan::Pro)
        ->and($apiKey->key_hash)->toBe(hash('sha256', $plainText))
        ->and(json_encode($apiKey->getAttributes()))->not->toContain($plainText);

    $this->withToken($plainText)->getJson('/charges')->assertOk();
});

it('rejects an unknown plan', function () {
    $this->artisan('api-key:create', ['client' => 'Loja', '--plan' => 'gold'])->assertFailed();

    expect(ApiKey::query()->count())->toBe(0);
});

it('revokes a key', function () {
    $apiKey = $this->withApiKey();

    $this->artisan('api-key:revoke', ['id' => $apiKey->id])->assertSuccessful();
    $this->getJson('/charges')->assertUnauthorized();

    $this->artisan('api-key:revoke', ['id' => 'nope'])->assertFailed();
});

it('does not share idempotency keys between API keys', function () {
    $payload = ['amount' => 100, 'currency' => 'BRL'];
    $headers = ['Idempotency-Key' => 'same'];

    $this->withApiKey();
    $first = $this->postJson('/charges', $payload, $headers)->assertCreated()->json('data.id');

    $this->withApiKey();
    $second = $this->postJson('/charges', $payload, $headers)
        ->assertCreated()
        ->assertHeaderMissing('Idempotent-Replayed')
        ->json('data.id');

    expect($second)->not->toBe($first);
});
