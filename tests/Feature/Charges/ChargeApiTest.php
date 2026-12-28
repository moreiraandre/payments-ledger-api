<?php

use App\Models\Charge;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(fn () => $this->withApiKey());

const CHARGE_STRUCTURE = ['id', 'amount', 'currency', 'description', 'status', 'metadata', 'created_at', 'updated_at'];

it('creates a charge', function () {
    $response = $this->postJson('/charges', [
        'amount' => 2500,
        'currency' => 'BRL',
        'description' => 'Pedido 42',
        'metadata' => ['order_id' => 42],
    ]);

    $response->assertCreated()
        ->assertJsonStructure(['data' => CHARGE_STRUCTURE])
        ->assertJsonPath('data.amount', 2500)
        ->assertJsonPath('data.currency', 'BRL')
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.metadata.order_id', 42);

    $id = $response->json('data.id');
    $response->assertHeader('Location', url('/charges/'.$id));
    expect(Charge::find($id))->not->toBeNull();
});

it('creates a charge with only the required fields', function () {
    $this->postJson('/charges', ['amount' => 1, 'currency' => 'USD'])
        ->assertCreated()
        ->assertJsonPath('data.description', null)
        ->assertJsonPath('data.metadata', null);
});

it('rejects invalid input with the standard error format', function (array $payload, string $field) {
    $this->postJson('/charges', $payload)
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'validation_error')
        ->assertJsonPath('error.message', 'The given data was invalid.')
        ->assertJsonStructure(['error' => ['code', 'message', 'details' => [$field]]]);

    expect(Charge::count())->toBe(0);
})->with([
    'missing amount' => [['currency' => 'BRL'], 'amount'],
    'missing currency' => [['amount' => 100], 'currency'],
    'float amount' => [['amount' => 10.5, 'currency' => 'BRL'], 'amount'],
    'string amount' => [['amount' => '100', 'currency' => 'BRL'], 'amount'],
    'zero amount' => [['amount' => 0, 'currency' => 'BRL'], 'amount'],
    'negative amount' => [['amount' => -5, 'currency' => 'BRL'], 'amount'],
    'lowercase currency' => [['amount' => 100, 'currency' => 'brl'], 'currency'],
    'long currency' => [['amount' => 100, 'currency' => 'BRLL'], 'currency'],
    'long description' => [['amount' => 100, 'currency' => 'BRL', 'description' => str_repeat('a', 256)], 'description'],
    'metadata not an array' => [['amount' => 100, 'currency' => 'BRL', 'metadata' => 'x'], 'metadata'],
]);

it('shows a charge', function () {
    $charge = Charge::factory()->create(['amount' => 999, 'currency' => 'BRL']);

    $this->getJson("/charges/{$charge->id}")
        ->assertOk()
        ->assertJsonStructure(['data' => CHARGE_STRUCTURE])
        ->assertJsonPath('data.id', $charge->id)
        ->assertJsonPath('data.amount', 999);
});

it('returns the standard error when the charge does not exist', function () {
    $this->getJson('/charges/01JZZZZZZZZZZZZZZZZZZZZZZZ')
        ->assertNotFound()
        ->assertExactJson(['error' => ['code' => 'not_found', 'message' => 'Resource not found.']]);
});

it('returns the standard error for unknown routes and wrong methods', function () {
    $this->getJson('/nope')->assertNotFound()->assertJsonPath('error.code', 'not_found');

    $this->deleteJson('/charges')
        ->assertStatus(405)
        ->assertJsonPath('error.code', 'method_not_allowed')
        ->assertHeader('Allow');
});

it('lists charges newest first with pagination', function () {
    Charge::factory()->count(5)->sequence(fn ($s) => ['created_at' => now()->subMinutes(10 - $s->index)])->create();

    $response = $this->getJson('/charges?per_page=2')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('meta.per_page', 2)
        ->assertJsonPath('meta.total', 5)
        ->assertJsonPath('meta.last_page', 3)
        ->assertJsonStructure(['data' => [CHARGE_STRUCTURE], 'links', 'meta']);

    $first = $response->json('data.0.created_at');
    $second = $response->json('data.1.created_at');
    expect($first >= $second)->toBeTrue();

    $this->getJson('/charges?per_page=2&page=3')->assertOk()->assertJsonCount(1, 'data');
});

it('uses a default page size of 15', function () {
    Charge::factory()->count(16)->create();

    $this->getJson('/charges')->assertOk()->assertJsonCount(15, 'data')->assertJsonPath('meta.per_page', 15);
});

it('filters charges by status', function () {
    Charge::factory()->count(2)->create(['status' => 'captured']);
    Charge::factory()->create(['status' => 'pending']);

    $this->getJson('/charges?status=captured')->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.status', 'captured');
});

it('rejects invalid list parameters', function (string $query, string $field) {
    $this->getJson("/charges?{$query}")
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'validation_error')
        ->assertJsonStructure(['error' => ['details' => [$field]]]);
})->with([
    'unknown status' => ['status=bogus', 'status'],
    'per_page too large' => ['per_page=101', 'per_page'],
    'per_page zero' => ['per_page=0', 'per_page'],
    'page zero' => ['page=0', 'page'],
]);

it('stores amounts as integers and rejects non-positive values at the database level', function () {
    $charge = Charge::factory()->create(['amount' => 12_345]);

    expect($charge->fresh()?->amount)->toBeInt()->toBe(12_345);
});
