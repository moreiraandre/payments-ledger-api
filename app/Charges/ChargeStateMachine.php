<?php

namespace App\Charges;

use App\Charges\Exceptions\InvalidChargeTransitionException;
use App\Enums\ChargeStatus;
use App\Ledger\NewEntry;
use App\Ledger\PostLedgerTransaction;
use App\Ledger\SystemAccounts;
use App\Models\Charge;
use App\Models\ChargeTransition;
use App\Models\LedgerTransaction;
use App\Outbox\OutboxRecorder;
use Illuminate\Support\Facades\DB;

/**
 * Única porta de entrada para mudar o status de uma cobrança.
 *
 * Em uma transação de banco: trava a cobrança, valida a transição, lança no ledger quando
 * aplicável (captura e estorno), atualiza o status e grava a linha de histórico. Se algo
 * falhar, nada é persistido.
 */
final class ChargeStateMachine
{
    public function __construct(
        private readonly PostLedgerTransaction $ledger,
        private readonly SystemAccounts $accounts,
        private readonly OutboxRecorder $outbox,
    ) {}

    /**
     * @throws InvalidChargeTransitionException
     */
    public function transition(Charge $charge, ChargeStatus $to, ?string $reason = null): Charge
    {
        return DB::transaction(function () use ($charge, $to, $reason): Charge {
            // Serializa transições concorrentes da mesma cobrança.
            $locked = Charge::query()->whereKey($charge->getKey())->lockForUpdate()->firstOrFail();
            $from = $locked->status;

            if (! $from->canTransitionTo($to)) {
                throw new InvalidChargeTransitionException($from, $to);
            }

            $ledgerTransaction = $this->postToLedger($locked, $to);

            $locked->status = $to;
            $locked->save();

            ChargeTransition::create([
                'charge_id' => $locked->id,
                'from_status' => $from,
                'to_status' => $to,
                'ledger_transaction_id' => $ledgerTransaction?->id,
                'reason' => $reason,
                'created_at' => now(),
            ]);

            // Mesma transação: o evento só existe se a transição for confirmada.
            $this->outbox->recordChargeEvent($locked, $from, $to, $reason, $ledgerTransaction?->id);

            return $locked;
        });
    }

    /**
     * Captura: o PSP passa a nos dever o valor (débito em ativo) e reconhecemos a receita.
     * Estorno: lançamento inverso. Demais transições não movimentam dinheiro.
     */
    private function postToLedger(Charge $charge, ChargeStatus $to): ?LedgerTransaction
    {
        $receivable = fn () => $this->accounts->pspReceivable($charge->currency)->id;
        $revenue = fn () => $this->accounts->chargeRevenue($charge->currency)->id;

        return match ($to) {
            ChargeStatus::Captured => $this->ledger->handle(
                "Capture of charge {$charge->id}",
                [NewEntry::debit($receivable(), $charge->amount), NewEntry::credit($revenue(), $charge->amount)],
                "charge:{$charge->id}:captured",
            ),
            ChargeStatus::Refunded => $this->ledger->handle(
                "Refund of charge {$charge->id}",
                [NewEntry::debit($revenue(), $charge->amount), NewEntry::credit($receivable(), $charge->amount)],
                "charge:{$charge->id}:refunded",
            ),
            default => null,
        };
    }
}
