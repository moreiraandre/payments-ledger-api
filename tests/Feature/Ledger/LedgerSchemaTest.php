<?php

use App\Enums\AccountType;
use App\Enums\EntryDirection;
use App\Models\Account;
use App\Models\LedgerEntry;
use App\Models\LedgerTransaction;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

function entryAttributes(array $overrides = []): array
{
    return array_merge([
        'ledger_transaction_id' => LedgerTransaction::factory()->create()->id,
        'account_id' => Account::factory()->create()->id,
        'direction' => EntryDirection::Debit,
        'amount' => 1000,
        'currency' => 'BRL',
    ], $overrides);
}

it('stores a double-entry transaction with integer cents', function () {
    $transaction = LedgerTransaction::factory()->create();
    $cash = Account::factory()->create(['type' => AccountType::Asset]);
    $revenue = Account::factory()->create(['type' => AccountType::Revenue]);

    LedgerEntry::create(entryAttributes([
        'ledger_transaction_id' => $transaction->id,
        'account_id' => $cash->id,
        'direction' => EntryDirection::Debit,
        'amount' => 12_345,
    ]));
    LedgerEntry::create(entryAttributes([
        'ledger_transaction_id' => $transaction->id,
        'account_id' => $revenue->id,
        'direction' => EntryDirection::Credit,
        'amount' => 12_345,
    ]));

    $entries = $transaction->entries()->get();

    expect($entries)->toHaveCount(2)
        ->and($entries->sum(fn (LedgerEntry $e) => $e->direction->sign() * $e->amount))->toBe(0)
        ->and($entries->first()?->amount)->toBeInt();
});

it('rejects a zero amount', function () {
    LedgerEntry::create(entryAttributes(['amount' => 0]));
})->throws(QueryException::class);

it('rejects negative amounts', function () {
    LedgerEntry::create(entryAttributes(['amount' => -1]));
})->throws(QueryException::class);

it('rejects an invalid direction at the database level', function () {
    DB::table('ledger_entries')->insert(entryAttributes(['direction' => 'sideways']) + [
        'created_at' => now(),
        'updated_at' => now(),
    ]);
})->throws(QueryException::class);

it('rejects an entry whose currency differs from the account currency', function () {
    LedgerEntry::create(entryAttributes(['currency' => 'USD']));
})->throws(QueryException::class);

it('rejects an invalid account type at the database level', function () {
    DB::table('accounts')->insert([
        'id' => '01JZZZZZZZZZZZZZZZZZZZZZZY',
        'code' => 'BAD',
        'name' => 'Bad',
        'type' => 'bogus',
        'currency' => 'BRL',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
})->throws(QueryException::class);

it('rejects a lowercase currency code', function () {
    Account::factory()->create(['currency' => 'brl']);
})->throws(QueryException::class);

it('rejects entries pointing to missing accounts or transactions', function () {
    LedgerEntry::create(entryAttributes(['account_id' => '01JZZZZZZZZZZZZZZZZZZZZZZZ']));
})->throws(QueryException::class);

it('keeps entries when trying to delete an account that has them', function () {
    $entry = LedgerEntry::create(entryAttributes());

    expect(fn () => $entry->account()->firstOrFail()->delete())->toThrow(QueryException::class);
});

it('enforces unique account codes', function () {
    Account::factory()->create(['code' => 'CASH']);
    Account::factory()->create(['code' => 'CASH']);
})->throws(QueryException::class);

it('enforces unique transaction references', function () {
    LedgerTransaction::factory()->create(['reference' => 'ref-1']);
    LedgerTransaction::factory()->create(['reference' => 'ref-1']);
})->throws(QueryException::class);
