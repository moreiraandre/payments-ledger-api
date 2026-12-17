<?php

use App\Ledger\Exceptions\InvalidLedgerTransactionException;
use App\Ledger\Exceptions\UnbalancedTransactionException;
use App\Ledger\NewEntry;
use App\Ledger\PostLedgerTransaction;
use App\Models\Account;
use App\Models\LedgerEntry;
use App\Models\LedgerTransaction;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function post(array $entries, string $description = 'test', ?string $reference = null): LedgerTransaction
{
    return app(PostLedgerTransaction::class)->handle($description, $entries, $reference);
}

it('posts a balanced transaction and updates balances', function () {
    $cash = Account::factory()->create();
    $revenue = Account::factory()->create();

    $transaction = post([
        NewEntry::debit($cash->id, 2_500),
        NewEntry::credit($revenue->id, 2_500),
    ], 'sale', 'sale-1');

    expect($transaction->entries)->toHaveCount(2)
        ->and($transaction->reference)->toBe('sale-1')
        ->and($cash->fresh()?->balance)->toBe(2_500)
        ->and($revenue->fresh()?->balance)->toBe(-2_500);
});

it('keeps the balance equal to the sum of the entries', function () {
    $a = Account::factory()->create();
    $b = Account::factory()->create();

    post([NewEntry::debit($a->id, 1_000), NewEntry::credit($b->id, 1_000)]);
    post([NewEntry::debit($b->id, 300), NewEntry::credit($a->id, 300)]);
    post([NewEntry::debit($a->id, 50), NewEntry::credit($b->id, 50)]);

    expect($a->fresh()?->balance)->toBe(750)
        ->and($a->computedBalance())->toBe(750)
        ->and($b->fresh()?->balance)->toBe(-750)
        ->and($b->computedBalance())->toBe(-750);
});

it('supports splitting a transaction across more than two entries', function () {
    $customer = Account::factory()->create();
    $revenue = Account::factory()->create();
    $fee = Account::factory()->create();

    post([
        NewEntry::debit($customer->id, 1_000),
        NewEntry::credit($revenue->id, 900),
        NewEntry::credit($fee->id, 100),
    ]);

    expect($customer->fresh()?->balance)->toBe(1_000)
        ->and($revenue->fresh()?->balance)->toBe(-900)
        ->and($fee->fresh()?->balance)->toBe(-100);
});

it('rejects a transaction whose debits and credits do not sum to zero', function () {
    $a = Account::factory()->create();
    $b = Account::factory()->create();

    post([NewEntry::debit($a->id, 1_000), NewEntry::credit($b->id, 999)]);
})->throws(UnbalancedTransactionException::class);

it('persists nothing when a transaction is rejected', function () {
    $a = Account::factory()->create();
    $b = Account::factory()->create();

    try {
        post([NewEntry::debit($a->id, 1_000), NewEntry::credit($b->id, 1)]);
    } catch (UnbalancedTransactionException) {
    }

    expect(LedgerTransaction::count())->toBe(0)
        ->and(LedgerEntry::count())->toBe(0)
        ->and($a->fresh()?->balance)->toBe(0);
});

it('requires the sum to be zero per currency', function () {
    $brl = Account::factory()->create(['currency' => 'BRL']);
    $usd = Account::factory()->create(['currency' => 'USD']);

    post([NewEntry::debit($brl->id, 1_000), NewEntry::credit($usd->id, 1_000)]);
})->throws(UnbalancedTransactionException::class);

it('rejects fewer than two entries', function () {
    $a = Account::factory()->create();

    post([NewEntry::debit($a->id, 1_000)]);
})->throws(InvalidLedgerTransactionException::class);

it('rejects non-positive amounts', function (int $amount) {
    $a = Account::factory()->create();
    $b = Account::factory()->create();

    post([NewEntry::debit($a->id, $amount), NewEntry::credit($b->id, $amount)]);
})->with([0, -100])->throws(InvalidLedgerTransactionException::class);

it('rejects unknown accounts', function () {
    $a = Account::factory()->create();

    post([NewEntry::debit($a->id, 100), NewEntry::credit('01JZZZZZZZZZZZZZZZZZZZZZZZ', 100)]);
})->throws(InvalidLedgerTransactionException::class, 'do not exist');
