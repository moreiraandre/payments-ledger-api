<?php

use App\Models\Charge;
use App\Models\Tenant;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::fake();
    $this->alice = Tenant::factory()->create(['name' => 'Alice']);
    $this->bob = Tenant::factory()->create(['name' => 'Bob']);
});

/** Autentica como `$tenant`. */
function actingAsTenant(Tenant $tenant): void
{
    test()->withApiKey(tenant: $tenant);
}

it('hides charges from other tenants on every charge route', function () {
    actingAsTenant($this->alice);
    $id = $this->postJson('/charges', ['amount' => 100, 'currency' => 'BRL'])->assertCreated()->json('data.id');
    $this->postJson("/charges/{$id}/pix")->assertCreated();

    actingAsTenant($this->bob);

    $this->getJson('/charges')->assertOk()->assertJsonCount(0, 'data');
    foreach (['', '/transitions', '/pix'] as $suffix) {
        $this->getJson("/charges/{$id}{$suffix}")->assertNotFound()->assertJsonPath('error.code', 'not_found');
    }
    foreach (['authorize', 'capture', 'refund', 'fail', 'pix', 'pix/simulate-payment'] as $action) {
        $this->postJson("/charges/{$id}/{$action}")->assertNotFound();
    }

    expect(Charge::query()->findOrFail($id)->status->value)->toBe('pending');

    actingAsTenant($this->alice);
    $this->getJson('/charges')->assertJsonCount(1, 'data');
    $this->getJson("/charges/{$id}")->assertOk();
});

it('ignores a tenant_id sent by the client', function () {
    actingAsTenant($this->alice);

    $id = $this->postJson('/charges', ['amount' => 100, 'currency' => 'BRL', 'tenant_id' => $this->bob->id])
        ->assertCreated()
        ->json('data.id');

    expect(Charge::query()->findOrFail($id)->tenant_id)->toBe($this->alice->id);
});

it('keeps webhooks and their deliveries inside the tenant', function () {
    actingAsTenant($this->bob);
    $bobEndpoint = $this->postJson('/webhook-endpoints', ['url' => 'http://bob.test/hooks'])->assertCreated()->json('data.id');

    actingAsTenant($this->alice);
    $aliceEndpoint = $this->postJson('/webhook-endpoints', ['url' => 'http://alice.test/hooks'])->assertCreated()->json('data.id');
    $this->postJson('/charges', ['amount' => 100, 'currency' => 'BRL'])->assertCreated();

    // O evento da Alice só gera entrega para o endpoint dela.
    $delivery = WebhookDelivery::query()->sole();
    expect($delivery->webhook_endpoint_id)->toBe($aliceEndpoint);

    actingAsTenant($this->bob);
    $this->getJson('/webhook-endpoints')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $bobEndpoint);
    $this->getJson('/webhook-deliveries')->assertJsonCount(0, 'data');
    $this->getJson("/webhook-deliveries?endpoint_id={$aliceEndpoint}")->assertJsonCount(0, 'data');
    $this->getJson("/webhook-deliveries/{$delivery->id}")->assertNotFound();
    $this->postJson("/webhook-deliveries/{$delivery->id}/resend")->assertNotFound();
    $this->deleteJson("/webhook-endpoints/{$aliceEndpoint}")->assertNotFound();

    expect(WebhookEndpoint::query()->count())->toBe(2);

    actingAsTenant($this->alice);
    $this->getJson('/webhook-deliveries')->assertJsonCount(1, 'data');
    $this->getJson("/webhook-deliveries/{$delivery->id}")->assertOk();
});

it('scopes idempotency keys by tenant, not by API key', function () {
    $payload = ['amount' => 100, 'currency' => 'BRL'];
    $headers = ['Idempotency-Key' => 'same'];

    actingAsTenant($this->alice);
    $first = $this->postJson('/charges', $payload, $headers)->assertCreated()->json('data.id');

    // Outra chave do mesmo tenant (rotação): é a mesma operação.
    actingAsTenant($this->alice);
    $this->postJson('/charges', $payload, $headers)
        ->assertHeader('Idempotent-Replayed', 'true')
        ->assertJsonPath('data.id', $first);

    actingAsTenant($this->bob);
    $this->postJson('/charges', $payload, $headers)
        ->assertCreated()
        ->assertHeaderMissing('Idempotent-Replayed');
});

it('reuses the tenant when creating another key for the same client', function () {
    $this->artisan('api-key:create', ['client' => 'Alice'])->assertSuccessful();

    expect(Tenant::query()->count())->toBe(2);
});

it('answers 404 to malformed ids', function () {
    actingAsTenant($this->alice);

    $this->getJson('/charges/abc')->assertNotFound();
    $this->getJson('/webhook-deliveries/abc')->assertNotFound();
    $this->deleteJson('/webhook-endpoints/abc')->assertNotFound();
});
