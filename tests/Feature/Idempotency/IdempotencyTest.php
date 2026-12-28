<?php

use App\Http\Middleware\AuthenticateApiKey;
use App\Models\Charge;
use App\Models\IdempotencyKey;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;

uses(RefreshDatabase::class);

beforeEach(fn () => $this->withApiKey());

const PAYLOAD = ['amount' => 2500, 'currency' => 'BRL', 'description' => 'Pedido 42'];

function postCharge(mixed $test, array $payload = PAYLOAD, ?string $key = 'key-1')
{
    return $test->postJson('/charges', $payload, $key === null ? [] : ['Idempotency-Key' => $key]);
}

it('processes every request normally when no key is sent', function () {
    postCharge($this, key: null)->assertCreated();
    postCharge($this, key: null)->assertCreated();

    expect(Charge::count())->toBe(2)->and(IdempotencyKey::count())->toBe(0);
});

it('replays the original response for the same key and body', function () {
    $first = postCharge($this)->assertCreated()->assertHeaderMissing('Idempotent-Replayed');
    $second = postCharge($this)->assertCreated()->assertHeader('Idempotent-Replayed', 'true');

    expect(Charge::count())->toBe(1)
        ->and($second->json())->toBe($first->json())
        ->and($second->headers->get('Location'))->toBe($first->headers->get('Location'));
});

it('treats JSON key order as the same request', function () {
    postCharge($this, ['amount' => 2500, 'currency' => 'BRL'])->assertCreated();
    postCharge($this, ['currency' => 'BRL', 'amount' => 2500])->assertCreated()->assertHeader('Idempotent-Replayed', 'true');

    expect(Charge::count())->toBe(1);
});

it('rejects the same key with a different body with 422', function () {
    postCharge($this)->assertCreated();

    postCharge($this, [...PAYLOAD, 'amount' => 9999])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'idempotency_key_reused');

    expect(Charge::count())->toBe(1);
});

it('creates a new charge for a different key', function () {
    postCharge($this, key: 'a')->assertCreated();
    postCharge($this, key: 'b')->assertCreated()->assertHeaderMissing('Idempotent-Replayed');

    expect(Charge::count())->toBe(2);
});

it('also replays client errors instead of reprocessing', function () {
    postCharge($this, ['amount' => 1.5, 'currency' => 'BRL'])->assertUnprocessable()->assertJsonPath('error.code', 'validation_error');
    postCharge($this, ['amount' => 1.5, 'currency' => 'BRL'])
        ->assertUnprocessable()
        ->assertHeader('Idempotent-Replayed', 'true')
        ->assertJsonPath('error.code', 'validation_error');
});

it('rejects an invalid key', function (string $key) {
    $this->postJson('/charges', PAYLOAD, ['Idempotency-Key' => $key])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'invalid_idempotency_key');

    expect(Charge::count())->toBe(0);
})->with([
    'blank' => ['   '],
    'too long' => [str_repeat('x', 256)],
]);

it('expires keys after the ttl and runs the request again', function () {
    postCharge($this)->assertCreated();

    $this->travel(config()->integer('idempotency.ttl_hours') + 1)->hours();

    // Expirada: mesmo com corpo diferente é uma requisição nova, não um conflito.
    postCharge($this, [...PAYLOAD, 'amount' => 777])
        ->assertCreated()
        ->assertHeaderMissing('Idempotent-Replayed')
        ->assertJsonPath('data.amount', 777);

    expect(Charge::count())->toBe(2)->and(IdempotencyKey::count())->toBe(1);
});

it('still replays just before the key expires', function () {
    postCharge($this)->assertCreated();

    $this->travel(config()->integer('idempotency.ttl_hours') - 1)->hours();

    postCharge($this)->assertCreated()->assertHeader('Idempotent-Replayed', 'true');
    expect(Charge::count())->toBe(1);
});

it('prunes expired keys', function () {
    postCharge($this, key: 'old')->assertCreated();
    $this->travel(config()->integer('idempotency.ttl_hours') + 1)->hours();
    postCharge($this, key: 'fresh')->assertCreated();

    $this->artisan('idempotency:prune')->assertSuccessful();

    expect(IdempotencyKey::pluck('key')->all())->toBe(['fresh']);
});

it('releases the key when the request fails with a server error so it can be retried', function () {
    $calls = 0;
    Route::post('/_flaky', function () use (&$calls) {
        $calls++;
        abort_if($calls === 1, 500);

        return response()->json(['ok' => true], 201);
    })->middleware([AuthenticateApiKey::class, 'idempotent']);

    $this->postJson('/_flaky', ['a' => 1], ['Idempotency-Key' => 'retry-me'])->assertStatus(500);
    expect(IdempotencyKey::count())->toBe(0);

    $this->postJson('/_flaky', ['a' => 1], ['Idempotency-Key' => 'retry-me'])
        ->assertCreated()
        ->assertHeaderMissing('Idempotent-Replayed');
    $this->postJson('/_flaky', ['a' => 1], ['Idempotency-Key' => 'retry-me'])
        ->assertCreated()
        ->assertHeader('Idempotent-Replayed', 'true');

    expect($calls)->toBe(2);
});

it('does not apply idempotency to safe methods', function () {
    Charge::factory()->create();

    $this->getJson('/charges', ['Idempotency-Key' => 'whatever'])->assertOk();
    expect(IdempotencyKey::count())->toBe(0);
});
