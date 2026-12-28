<?php

use App\Enums\ApiPlan;
use App\Models\Charge;
use App\Models\PersonalAccessToken;
use App\Models\Tenant;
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

it('rejects an unknown key, a malformed one, the stored hash and a revoked key', function () {
    $this->withApiKey();
    $hash = PersonalAccessToken::query()->sole()->token;

    foreach (['sk_unknown', 'abc|sk_unknown', '1|sk_unknown', Str::uuid7().'|sk_unknown', $hash] as $token) {
        $this->withToken($token)->getJson('/charges')->assertUnauthorized();
    }

    $plainText = $this->withApiKey();
    PersonalAccessToken::findToken($plainText)?->delete();
    $this->getJson('/charges')->assertUnauthorized();
});

it('answers 401 even when the client does not ask for JSON', function () {
    $this->get('/charges')->assertUnauthorized()->assertJsonPath('error.code', 'unauthenticated');
    $this->withToken('abc|sk_unknown')->post('/charges')->assertUnauthorized();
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
    preg_match('/\S+\|sk_\S+/', Artisan::output(), $matches);
    $plainText = $matches[0];
    $token = PersonalAccessToken::query()->sole();

    expect(Tenant::query()->sole()->plan)->toBe(ApiPlan::Pro)
        ->and($token->token)->toBe(hash('sha256', Str::after($plainText, '|')))
        ->and(json_encode($token->getAttributes()))->not->toContain(Str::after($plainText, '|'));

    $this->withToken($plainText)->getJson('/charges')->assertOk();
});

it('keeps the client plan when another key is created without --plan', function () {
    $this->artisan('api-key:create', ['client' => 'Loja', '--plan' => 'enterprise'])->assertSuccessful();
    $this->artisan('api-key:create', ['client' => 'Loja'])->assertSuccessful();

    expect(Tenant::query()->sole()->plan)->toBe(ApiPlan::Enterprise)
        ->and(PersonalAccessToken::query()->count())->toBe(2);
});

it('rejects an unknown plan', function () {
    $this->artisan('api-key:create', ['client' => 'Loja', '--plan' => 'gold'])->assertFailed();

    expect(PersonalAccessToken::query()->count())->toBe(0);
});

it('revokes a key', function () {
    $this->withApiKey();

    $this->artisan('api-key:revoke', ['id' => PersonalAccessToken::query()->sole()->id])->assertSuccessful();
    $this->getJson('/charges')->assertUnauthorized();

    $this->artisan('api-key:revoke', ['id' => 'nope'])->assertFailed();
});
