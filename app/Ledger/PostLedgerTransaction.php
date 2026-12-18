<?php

namespace App\Ledger;

use App\Ledger\Exceptions\InvalidLedgerTransactionException;
use App\Ledger\Exceptions\UnbalancedTransactionException;
use App\Models\Account;
use App\Models\LedgerEntry;
use App\Models\LedgerTransaction;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Lança uma transação de dupla entrada de forma atômica.
 *
 * Tudo acontece em uma única transação de banco: as contas envolvidas são
 * travadas (SELECT ... FOR UPDATE, em ordem de id para evitar deadlock), a
 * transação e suas entradas são gravadas e o saldo materializado é atualizado.
 * Se qualquer passo falhar, nada é persistido.
 */
final class PostLedgerTransaction
{
    /** Tentativas em caso de deadlock/serialização. */
    private const int ATTEMPTS = 3;

    /**
     * @param  list<NewEntry>  $entries
     *
     * @throws InvalidLedgerTransactionException
     * @throws UnbalancedTransactionException
     */
    public function handle(
        string $description,
        array $entries,
        ?string $reference = null,
        ?CarbonInterface $postedAt = null,
    ): LedgerTransaction {
        $this->assertWellFormed($entries);

        return DB::transaction(function () use ($description, $entries, $reference, $postedAt): LedgerTransaction {
            $accounts = $this->lockAccounts($entries);

            $this->assertBalanced($entries, $accounts);

            $transaction = LedgerTransaction::create([
                'reference' => $reference,
                'description' => $description,
                'posted_at' => $postedAt ?? now(),
            ]);

            /** @var array<string, int> $deltas */
            $deltas = [];

            foreach ($entries as $entry) {
                LedgerEntry::create([
                    'ledger_transaction_id' => $transaction->id,
                    'account_id' => $entry->accountId,
                    'direction' => $entry->direction,
                    'amount' => $entry->amount,
                    'currency' => $accounts[$entry->accountId]->currency,
                ]);

                $deltas[$entry->accountId] = ($deltas[$entry->accountId] ?? 0) + $entry->signedAmount();
            }

            foreach ($deltas as $accountId => $delta) {
                $account = $accounts[$accountId];
                $account->balance += $delta;
                $account->save();
            }

            return $transaction->load('entries');
        }, self::ATTEMPTS);
    }

    /**
     * @param  list<NewEntry>  $entries
     */
    private function assertWellFormed(array $entries): void
    {
        if (count($entries) < 2) {
            throw new InvalidLedgerTransactionException('A transaction needs at least two entries.');
        }

        foreach ($entries as $entry) {
            if ($entry->amount <= 0) {
                throw new InvalidLedgerTransactionException('Entry amounts must be positive integers (cents).');
            }
        }
    }

    /**
     * @param  list<NewEntry>  $entries
     * @return Collection<string, Account>
     */
    private function lockAccounts(array $entries): Collection
    {
        $ids = array_values(array_unique(array_map(fn (NewEntry $e): string => $e->accountId, $entries)));
        sort($ids);

        // O tipo nativo uuid do PostgreSQL rejeita ids malformados com erro de SQL.
        if (array_filter($ids, fn (string $id): bool => ! Str::isUuid($id)) !== []) {
            throw new InvalidLedgerTransactionException('One or more accounts do not exist.');
        }

        /** @var Collection<string, Account> $accounts */
        $accounts = Account::query()
            ->whereIn('id', $ids)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        if ($accounts->count() !== count($ids)) {
            throw new InvalidLedgerTransactionException('One or more accounts do not exist.');
        }

        return $accounts;
    }

    /**
     * A soma com sinal das entradas deve ser zero em cada moeda.
     *
     * @param  list<NewEntry>  $entries
     * @param  Collection<string, Account>  $accounts
     */
    private function assertBalanced(array $entries, Collection $accounts): void
    {
        /** @var array<string, int> $totals */
        $totals = [];

        foreach ($entries as $entry) {
            $currency = $accounts[$entry->accountId]->currency;
            $totals[$currency] = ($totals[$currency] ?? 0) + $entry->signedAmount();
        }

        foreach ($totals as $currency => $total) {
            if ($total !== 0) {
                throw new UnbalancedTransactionException(
                    "Debits and credits do not balance in {$currency} (difference: {$total})."
                );
            }
        }
    }
}
