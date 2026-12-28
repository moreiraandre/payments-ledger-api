<?php

use App\Enums\ApiPlan;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(fn () => config(['api.rate_limits' => ['free' => 2, 'pro' => 4, 'enterprise' => 6]]));

it('limits requests per minute according to the plan', function (ApiPlan $plan, int $limit) {
    $this->withApiKey($plan);

    for ($i = 1; $i <= $limit; $i++) {
        $this->getJson('/charges')->assertOk()
            ->assertHeader('X-RateLimit-Limit', (string) $limit)
            ->assertHeader('X-RateLimit-Remaining', (string) ($limit - $i));
    }

    $this->getJson('/charges')
        ->assertTooManyRequests()
        ->assertHeader('Retry-After')
        ->assertJsonPath('error.code', 'rate_limited');
})->with([
    'free' => [ApiPlan::Free, 2],
    'pro' => [ApiPlan::Pro, 4],
    'enterprise' => [ApiPlan::Enterprise, 6],
]);

it('counts each key separately and resets after a minute', function () {
    $this->withApiKey(ApiPlan::Free);
    $this->getJson('/charges')->assertOk();
    $this->getJson('/charges')->assertOk();
    $this->getJson('/charges')->assertTooManyRequests();

    $this->travel(61)->seconds();
    $this->getJson('/charges')->assertOk();
    $this->getJson('/charges')->assertOk();
    $this->getJson('/charges')->assertTooManyRequests();

    $this->withApiKey(ApiPlan::Free);
    $this->getJson('/charges')->assertOk();
});
