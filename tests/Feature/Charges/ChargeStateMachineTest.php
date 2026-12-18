<?php

use App\Charges\ChargeStateMachine;
use App\Charges\Exceptions\InvalidChargeTransitionException;
use App\Enums\ChargeStatus;
use App\Ledger\SystemAccounts;
use App\Models\Charge;
use App\Models\ChargeTransition;
use App\Models\LedgerEntry;
use App\Models\LedgerTransaction;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

function machine(): ChargeStateMachine
{
    return app(ChargeStateMachine::class);
}

function chargeIn(ChargeStatus $status, int $amount = 5_000): Charge
{
    return Charge::factory()->create(['status' => $status, 'amount' => $amount, 'currency' => 'BRL']);
}

it('performs every valid transition and records it in the history', function (ChargeStatus $from, ChargeStatus $to) {
    $charge = chargeIn($from);

    $result = machine()->transition($charge, $to, 'because');

    expect($result->status)->toBe($to)
        ->and($charge->fresh()?->status)->toBe($to);

    $row = ChargeTransition::query()->where('charge_id', $charge->id)->sole();
    expect($row->from_status)->toBe($from)
        ->and($row->to_status)->toBe($to)
        ->and($row->reason)->toBe('because');
})->with([
    'pending -> authorized' => [ChargeStatus::Pending, ChargeStatus::Authorized],
    'pending -> failed' => [ChargeStatus::Pending, ChargeStatus::Failed],
    'authorized -> captured' => [ChargeStatus::Authorized, ChargeStatus::Captured],
    'authorized -> failed' => [ChargeStatus::Authorized, ChargeStatus::Failed],
    'captured -> refunded' => [ChargeStatus::Captured, ChargeStatus::Refunded],
]);

it('rejects every invalid transition and persists nothing', function (ChargeStatus $from, ChargeStatus $to) {
    $charge = chargeIn($from);

    expect(fn () => machine()->transition($charge, $to))->toThrow(InvalidChargeTransitionException::class);

    expect($charge->fresh()?->status)->toBe($from)
        ->and(ChargeTransition::count())->toBe(0)
        ->and(LedgerTransaction::count())->toBe(0);
})->with(function () {
    foreach (ChargeStatus::cases() as $from) {
        foreach (ChargeStatus::cases() as $to) {
            if (! $from->canTransitionTo($to)) {
                yield "{$from->value} -> {$to->value}" => [$from, $to];
            }
        }
    }
});

it('does not touch the ledger on authorize or fail', function (ChargeStatus $from, ChargeStatus $to) {
    machine()->transition(chargeIn($from), $to);

    expect(LedgerTransaction::count())->toBe(0)
        ->and(ChargeTransition::sole()->ledger_transaction_id)->toBeNull();
})->with([
    [ChargeStatus::Pending, ChargeStatus::Authorized],
    [ChargeStatus::Pending, ChargeStatus::Failed],
    [ChargeStatus::Authorized, ChargeStatus::Failed],
]);

it('posts a balanced ledger transaction on capture', function () {
    $charge = chargeIn(ChargeStatus::Authorized, 12_345);

    machine()->transition($charge, ChargeStatus::Captured);

    $accounts = app(SystemAccounts::class);
    $transition = ChargeTransition::sole();
    $ledger = LedgerTransaction::sole();

    expect($ledger->reference)->toBe("charge:{$charge->id}:captured")
        ->and($transition->ledger_transaction_id)->toBe($ledger->id)
        ->and(LedgerEntry::count())->toBe(2)
        ->and($accounts->pspReceivable('BRL')->balance)->toBe(12_345)
        ->and($accounts->chargeRevenue('BRL')->balance)->toBe(-12_345)
        ->and($accounts->pspReceivable('BRL')->computedBalance())->toBe(12_345);
});

it('reverses the ledger postings on refund', function () {
    $charge = chargeIn(ChargeStatus::Authorized, 7_000);

    machine()->transition($charge, ChargeStatus::Captured);
    machine()->transition($charge, ChargeStatus::Refunded);

    $accounts = app(SystemAccounts::class);

    expect(LedgerTransaction::count())->toBe(2)
        ->and(LedgerTransaction::where('reference', "charge:{$charge->id}:refunded")->exists())->toBeTrue()
        ->and($accounts->pspReceivable('BRL')->balance)->toBe(0)
        ->and($accounts->chargeRevenue('BRL')->balance)->toBe(0)
        ->and(ChargeTransition::count())->toBe(2);
});

it('keeps one ledger account pair per currency', function () {
    machine()->transition(Charge::factory()->create(['status' => 'authorized', 'amount' => 100, 'currency' => 'BRL']), ChargeStatus::Captured);
    machine()->transition(Charge::factory()->create(['status' => 'authorized', 'amount' => 200, 'currency' => 'USD']), ChargeStatus::Captured);
    machine()->transition(Charge::factory()->create(['status' => 'authorized', 'amount' => 300, 'currency' => 'BRL']), ChargeStatus::Captured);

    $accounts = app(SystemAccounts::class);

    expect($accounts->pspReceivable('BRL')->balance)->toBe(400)
        ->and($accounts->pspReceivable('USD')->balance)->toBe(200)
        ->and(DB::table('accounts')->count())->toBe(4);
});

it('rolls back the status and history when the ledger posting fails', function () {
    $charge = chargeIn(ChargeStatus::Authorized);
    // Referência já usada: o lançamento no ledger viola a unicidade e a transição inteira é desfeita.
    LedgerTransaction::factory()->create(['reference' => "charge:{$charge->id}:captured"]);

    expect(fn () => machine()->transition($charge, ChargeStatus::Captured))->toThrow(QueryException::class);

    expect($charge->fresh()?->status)->toBe(ChargeStatus::Authorized)
        ->and(ChargeTransition::count())->toBe(0)
        ->and(LedgerEntry::count())->toBe(0);
});

it('walks the whole lifecycle with an auditable history', function () {
    $charge = chargeIn(ChargeStatus::Pending);

    foreach ([ChargeStatus::Authorized, ChargeStatus::Captured, ChargeStatus::Refunded] as $status) {
        machine()->transition($charge, $status);
    }

    expect($charge->transitions()->get()->map(fn (ChargeTransition $t) => [$t->from_status?->value, $t->to_status->value])->all())
        ->toBe([['pending', 'authorized'], ['authorized', 'captured'], ['captured', 'refunded']]);
});

it('does not allow updating or deleting history rows', function () {
    machine()->transition(chargeIn(ChargeStatus::Pending), ChargeStatus::Authorized);

    expect(fn () => DB::table('charge_transitions')->update(['reason' => 'tampered']))->toThrow(QueryException::class);
});

it('does not allow deleting history rows', function () {
    machine()->transition(chargeIn(ChargeStatus::Pending), ChargeStatus::Authorized);

    expect(fn () => DB::table('charge_transitions')->delete())->toThrow(QueryException::class);
});
