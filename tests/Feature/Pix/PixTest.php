<?php

use App\Enums\ChargeStatus;
use App\Enums\PixPaymentStatus;
use App\Models\Charge;
use App\Models\LedgerTransaction;
use App\Models\PixPayment;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use App\Pix\BrCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

uses(RefreshDatabase::class);

beforeEach(fn () => $this->withApiKey());

function pendingBrlCharge(int $amount = 2500): Charge
{
    return Charge::factory()->create(['amount' => $amount, 'currency' => 'BRL', 'status' => ChargeStatus::Pending]);
}

function e2e(string $suffix = 'AAAAAAAAAAA'): string
{
    return 'E00000000202612191200'.$suffix; // 32 caracteres
}

// --- Geração ------------------------------------------------------------------------

it('creates a simulated Pix with a valid BR Code and QR code', function () {
    $charge = pendingBrlCharge(2500);

    $response = $this->postJson("/charges/{$charge->id}/pix")->assertCreated()
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.simulated', true)
        ->assertJsonPath('data.amount', 2500)
        ->assertJsonPath('data.charge_id', $charge->id);

    $brcode = $response->json('data.brcode');
    $fields = BrCode::parse($brcode); // lança se o CRC16 não conferir

    expect($fields['54'])->toBe('25.00')
        ->and(BrCode::parseTlv($fields['62'])['05'])->toBe($response->json('data.txid'))
        ->and($response->json('data.qr_code'))->toStartWith('data:image/svg+xml;base64,')
        ->and(base64_decode(Str::after($response->json('data.qr_code'), 'base64,')))->toContain('<svg');
});

it('returns the same Pix when generated twice', function () {
    $charge = pendingBrlCharge();

    $first = $this->postJson("/charges/{$charge->id}/pix")->assertCreated()->json('data');
    $second = $this->postJson("/charges/{$charge->id}/pix")->assertOk()->json('data');

    expect($second['txid'])->toBe($first['txid'])->and(PixPayment::query()->count())->toBe(1);
});

it('renews an expired unpaid Pix with a new txid and BR Code', function () {
    $charge = pendingBrlCharge();
    $first = $this->postJson("/charges/{$charge->id}/pix")->json('data');

    $this->travel(config()->integer('pix.expires_in') + 1)->seconds();

    $second = $this->postJson("/charges/{$charge->id}/pix")->assertOk()->json('data');

    expect($second['txid'])->not->toBe($first['txid'])
        ->and($second['brcode'])->not->toBe($first['brcode'])
        ->and(PixPayment::query()->count())->toBe(1);
});

it('refuses non-BRL and non-pending charges', function () {
    $usd = Charge::factory()->create(['currency' => 'USD', 'status' => ChargeStatus::Pending]);
    $captured = Charge::factory()->create(['currency' => 'BRL', 'status' => ChargeStatus::Captured]);

    $this->postJson("/charges/{$usd->id}/pix")->assertStatus(422)->assertJsonPath('error.code', 'pix_currency_not_supported');
    $this->postJson("/charges/{$captured->id}/pix")->assertStatus(409)->assertJsonPath('error.code', 'charge_not_payable');
    $this->postJson('/charges/'.Str::uuid7().'/pix')->assertNotFound();
    expect(PixPayment::query()->count())->toBe(0);
});

it('shows the Pix only after it was generated', function () {
    $charge = pendingBrlCharge();

    $this->getJson("/charges/{$charge->id}/pix")->assertNotFound()->assertJsonPath('error.code', 'pix_not_found');

    $txid = $this->postJson("/charges/{$charge->id}/pix")->json('data.txid');
    $this->getJson("/charges/{$charge->id}/pix")->assertOk()->assertJsonPath('data.txid', $txid);
});

// --- Callback ---------------------------------------------------------------------------

it('confirms the payment through the callback: charge captured and ledger posted', function () {
    $charge = pendingBrlCharge(2500);
    $pix = $this->postJson("/charges/{$charge->id}/pix")->json('data');

    $this->postJson('/pix/callback', ['txid' => $pix['txid'], 'amount' => 2500, 'end_to_end_id' => e2e()])
        ->assertOk()
        ->assertJsonPath('data.status', 'paid')
        ->assertJsonPath('data.end_to_end_id', e2e());

    expect($charge->refresh()->status)->toBe(ChargeStatus::Captured)
        ->and(LedgerTransaction::query()->count())->toBe(1)
        ->and(PixPayment::query()->sole()->status)->toBe(PixPaymentStatus::Paid);

    $this->getJson("/charges/{$charge->id}/transitions")->assertOk()
        ->assertJsonPath('data.0.to', 'authorized')->assertJsonPath('data.0.reason', 'pix')
        ->assertJsonPath('data.1.to', 'captured')->assertJsonPath('data.1.reason', 'pix');
});

it('treats a repeated callback with the same end_to_end_id as a no-op', function () {
    $charge = pendingBrlCharge();
    $pix = $this->postJson("/charges/{$charge->id}/pix")->json('data');
    $body = ['txid' => $pix['txid'], 'amount' => 2500, 'end_to_end_id' => e2e()];

    $this->postJson('/pix/callback', $body)->assertOk();
    $this->postJson('/pix/callback', $body)->assertOk()->assertJsonPath('data.status', 'paid');

    expect(LedgerTransaction::query()->count())->toBe(1);
});

it('rejects a second payment with a different end_to_end_id', function () {
    $charge = pendingBrlCharge();
    $pix = $this->postJson("/charges/{$charge->id}/pix")->json('data');

    $this->postJson('/pix/callback', ['txid' => $pix['txid'], 'amount' => 2500, 'end_to_end_id' => e2e('AAAAAAAAAAA')])->assertOk();
    $this->postJson('/pix/callback', ['txid' => $pix['txid'], 'amount' => 2500, 'end_to_end_id' => e2e('BBBBBBBBBBB')])
        ->assertStatus(409)->assertJsonPath('error.code', 'pix_already_paid');

    expect(LedgerTransaction::query()->count())->toBe(1);
});

it('rejects a payment with the wrong amount and leaves the charge pending', function () {
    $charge = pendingBrlCharge(2500);
    $pix = $this->postJson("/charges/{$charge->id}/pix")->json('data');

    $this->postJson('/pix/callback', ['txid' => $pix['txid'], 'amount' => 2499, 'end_to_end_id' => e2e()])
        ->assertStatus(422)->assertJsonPath('error.code', 'pix_amount_mismatch')
        ->assertJsonPath('error.details.expected', 2500)->assertJsonPath('error.details.received', 2499);

    expect($charge->refresh()->status)->toBe(ChargeStatus::Pending)->and(LedgerTransaction::query()->count())->toBe(0);
});

it('rejects a payment after the QR code expired', function () {
    $charge = pendingBrlCharge();
    $pix = $this->postJson("/charges/{$charge->id}/pix")->json('data');

    $this->travel(config()->integer('pix.expires_in') + 1)->seconds();

    $this->postJson('/pix/callback', ['txid' => $pix['txid'], 'amount' => 2500, 'end_to_end_id' => e2e()])
        ->assertStatus(409)->assertJsonPath('error.code', 'pix_expired');
    expect($charge->refresh()->status)->toBe(ChargeStatus::Pending);
});

it('rejects an unknown txid', function () {
    $this->postJson('/pix/callback', ['txid' => 'DOESNOTEXIST', 'amount' => 100, 'end_to_end_id' => e2e()])
        ->assertNotFound()->assertJsonPath('error.code', 'pix_not_found');
});

it('rejects reusing an end_to_end_id on another payment', function () {
    $a = $this->postJson('/charges/'.pendingBrlCharge()->id.'/pix')->json('data');
    $b = $this->postJson('/charges/'.pendingBrlCharge()->id.'/pix')->json('data');

    $this->postJson('/pix/callback', ['txid' => $a['txid'], 'amount' => 2500, 'end_to_end_id' => e2e()])->assertOk();
    $this->postJson('/pix/callback', ['txid' => $b['txid'], 'amount' => 2500, 'end_to_end_id' => e2e()])
        ->assertStatus(409)->assertJsonPath('error.code', 'pix_duplicate_end_to_end_id');
});

it('does not capture a charge that left the pending state meanwhile', function () {
    $charge = pendingBrlCharge();
    $pix = $this->postJson("/charges/{$charge->id}/pix")->json('data');
    $this->postJson("/charges/{$charge->id}/fail")->assertOk();

    $this->postJson('/pix/callback', ['txid' => $pix['txid'], 'amount' => 2500, 'end_to_end_id' => e2e()])
        ->assertStatus(409)->assertJsonPath('error.code', 'invalid_transition');

    expect(PixPayment::query()->sole()->status)->toBe(PixPaymentStatus::Pending)->and(LedgerTransaction::query()->count())->toBe(0);
});

it('validates the callback payload', function (array $body, string $field) {
    $this->postJson('/pix/callback', $body)->assertUnprocessable()->assertJsonStructure(['error' => ['details' => [$field]]]);
})->with([
    'missing everything' => [[], 'txid'],
    'float amount' => [['txid' => 'ABC', 'amount' => 25.5, 'end_to_end_id' => 'E00000000202612191200AAAAAAAAAAA'], 'amount'],
    'zero amount' => [['txid' => 'ABC', 'amount' => 0, 'end_to_end_id' => 'E00000000202612191200AAAAAAAAAAA'], 'amount'],
    'bad e2e' => [['txid' => 'ABC', 'amount' => 100, 'end_to_end_id' => 'nope'], 'end_to_end_id'],
    'bad txid' => [['txid' => 'has space', 'amount' => 100, 'end_to_end_id' => 'E00000000202612191200AAAAAAAAAAA'], 'txid'],
]);

// --- Simulação do pagamento e fluxo completo ------------------------------------------------

it('simulates the customer paying the QR code', function () {
    $charge = pendingBrlCharge();
    $this->postJson("/charges/{$charge->id}/pix");

    $response = $this->postJson("/charges/{$charge->id}/pix/simulate-payment")->assertOk()->assertJsonPath('data.status', 'paid');

    expect($response->json('data.end_to_end_id'))->toMatch('/^E[A-Z0-9]{31}$/')
        ->and($charge->refresh()->status)->toBe(ChargeStatus::Captured);
});

it('can be switched off and needs a generated Pix', function () {
    $charge = pendingBrlCharge();

    $this->postJson("/charges/{$charge->id}/pix/simulate-payment")->assertNotFound()->assertJsonPath('error.code', 'pix_not_found');

    $this->postJson("/charges/{$charge->id}/pix");
    config(['pix.simulation_enabled' => false]);

    $this->postJson("/charges/{$charge->id}/pix/simulate-payment")->assertNotFound()->assertJsonPath('error.code', 'simulation_disabled');
    expect($charge->refresh()->status)->toBe(ChargeStatus::Pending);
});

it('runs the whole flow: create charge, generate Pix, simulate payment, webhook fired', function () {
    Http::fake(['client.test/*' => Http::response('ok', 200)]);
    config(['webhooks.require_https' => true, 'webhooks.allow_private_hosts' => false]);
    WebhookEndpoint::query()->create([
        'tenant_id' => TestCase::tenant()->id,
        'id' => (string) Str::uuid7(), 'url' => 'https://client.test/hooks', 'secret' => 'whsec_test',
        'events' => ['charge.authorized', 'charge.captured'], 'active' => true,
    ]);

    $id = $this->postJson('/charges', ['amount' => 8990, 'currency' => 'BRL', 'description' => 'Pedido 42'])->assertCreated()->json('data.id');
    $this->postJson("/charges/{$id}/pix")->assertCreated();
    $this->postJson("/charges/{$id}/pix/simulate-payment")->assertOk();

    $this->getJson("/charges/{$id}")->assertJsonPath('data.status', 'captured');

    expect(WebhookDelivery::query()->orderBy('id')->pluck('event_type')->all())->toBe(['charge.authorized', 'charge.captured']);
    Http::assertSent(fn (Request $r): bool => $r->header('Webhook-Event')[0] === 'charge.captured'
        && json_decode($r->body(), true)['data']['charge']['id'] === $id
        && json_decode($r->body(), true)['data']['transition']['reason'] === 'pix');
});
