<?php

use App\Models\Charge;
use App\Models\ChargeTransition;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(fn () => $this->withApiKey());

it('records the initial pending state when a charge is created', function () {
    $id = $this->postJson('/charges', ['amount' => 100, 'currency' => 'BRL'])->assertCreated()->json('data.id');

    $this->getJson("/charges/{$id}/transitions")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.from', null)
        ->assertJsonPath('data.0.to', 'pending');
});

it('runs the happy path through the API', function () {
    $id = $this->postJson('/charges', ['amount' => 2500, 'currency' => 'BRL'])->json('data.id');

    $this->postJson("/charges/{$id}/authorize", ['reason' => 'card ok'])->assertOk()->assertJsonPath('data.status', 'authorized');
    $this->postJson("/charges/{$id}/capture")->assertOk()->assertJsonPath('data.status', 'captured');
    $this->postJson("/charges/{$id}/refund", ['reason' => 'customer request'])->assertOk()->assertJsonPath('data.status', 'refunded');

    $history = $this->getJson("/charges/{$id}/transitions")->assertOk()->json('data');

    expect(array_column($history, 'to'))->toBe(['pending', 'authorized', 'captured', 'refunded'])
        ->and($history[1]['reason'])->toBe('card ok')
        ->and($history[2]['ledger_transaction_id'])->not->toBeNull()
        ->and($history[3]['ledger_transaction_id'])->not->toBeNull()
        ->and($history[1]['ledger_transaction_id'])->toBeNull();
});

it('can fail a pending charge', function () {
    $id = $this->postJson('/charges', ['amount' => 100, 'currency' => 'BRL'])->json('data.id');

    $this->postJson("/charges/{$id}/fail", ['reason' => 'declined'])->assertOk()->assertJsonPath('data.status', 'failed');
});

it('returns 409 with the standard error for an invalid transition', function (string $verb, string $status) {
    $charge = Charge::factory()->create(['status' => $status]);

    $this->postJson("/charges/{$charge->id}/{$verb}")
        ->assertStatus(409)
        ->assertJsonPath('error.code', 'invalid_transition')
        ->assertJsonPath('error.details.from', $status);

    expect($charge->fresh()?->status->value)->toBe($status)->and(ChargeTransition::count())->toBe(0);
})->with([
    'capture a pending charge' => ['capture', 'pending'],
    'refund a pending charge' => ['refund', 'pending'],
    'authorize twice' => ['authorize', 'authorized'],
    'refund an authorized charge' => ['refund', 'authorized'],
    'capture twice' => ['capture', 'captured'],
    'fail a captured charge' => ['fail', 'captured'],
    'authorize a failed charge' => ['authorize', 'failed'],
    'refund twice' => ['refund', 'refunded'],
]);

it('returns 404 for transitions on unknown charges', function () {
    $this->postJson('/charges/01JZZZZZZZZZZZZZZZZZZZZZZZ/capture')->assertNotFound()->assertJsonPath('error.code', 'not_found');
    $this->getJson('/charges/01JZZZZZZZZZZZZZZZZZZZZZZZ/transitions')->assertNotFound();
});

it('validates the reason', function () {
    $charge = Charge::factory()->create();

    $this->postJson("/charges/{$charge->id}/authorize", ['reason' => str_repeat('a', 256)])
        ->assertUnprocessable()
        ->assertJsonStructure(['error' => ['details' => ['reason']]]);
});

it('replays a transition with the same Idempotency-Key instead of failing with 409', function () {
    $charge = Charge::factory()->create(['status' => 'pending']);
    $headers = ['Idempotency-Key' => 'auth-1'];

    $this->postJson("/charges/{$charge->id}/authorize", [], $headers)->assertOk();
    $this->postJson("/charges/{$charge->id}/authorize", [], $headers)
        ->assertOk()
        ->assertHeader('Idempotent-Replayed', 'true');

    expect(ChargeTransition::count())->toBe(1);
});
