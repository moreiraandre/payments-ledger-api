<?php

namespace App\Outbox;

use App\Enums\ChargeStatus;
use App\Enums\OutboxStatus;
use App\Http\Middleware\AssignCorrelationId;
use App\Jobs\PublishOutboxEvent;
use App\Models\Charge;
use App\Models\OutboxEvent;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Keepsuit\LaravelOpenTelemetry\Facades\Meter;

/**
 * Grava eventos de domínio no outbox. Deve ser chamado DENTRO da transação da mudança de
 * estado: se ela for desfeita, o evento também some; se for confirmada, o evento existe
 * mesmo que a aplicação caia em seguida (o varredor o publica).
 */
final class OutboxRecorder
{
    public function recordChargeEvent(Charge $charge, ?ChargeStatus $from, ChargeStatus $to, ?string $reason = null, ?string $ledgerTransactionId = null): OutboxEvent
    {
        $type = $to === ChargeStatus::Pending ? 'charge.created' : 'charge.'.$to->value;

        $event = OutboxEvent::create([
            'tenant_id' => $charge->tenant_id,
            // Gravado porque o varredor publica fora da requisição, sem o Context original.
            'correlation_id' => Context::get(AssignCorrelationId::KEY),
            'type' => $type,
            'aggregate_type' => 'charge',
            'aggregate_id' => $charge->id,
            'payload' => [
                'charge' => [
                    'id' => $charge->id,
                    'amount' => $charge->amount,
                    'currency' => $charge->currency,
                    'description' => $charge->description,
                    'status' => $to->value,
                    'metadata' => $charge->metadata,
                ],
                'transition' => [
                    'from' => $from?->value,
                    'to' => $to->value,
                    'reason' => $reason,
                    'ledger_transaction_id' => $ledgerTransactionId,
                ],
            ],
            'status' => OutboxStatus::Pending,
            'created_at' => now(),
        ]);

        // Caminho rápido: só dispara depois do commit. O varredor cobre o caso de falha aqui.
        DB::afterCommit(fn () => PublishOutboxEvent::dispatch($event->id));

        DB::afterCommit(function () use ($charge, $type, $event): void {
            Log::info('charge event recorded', ['type' => $type, 'charge_id' => $charge->id, 'event_id' => $event->id]);
            Meter::counter('charge.events')->add(1, ['type' => $type]);
        });

        return $event;
    }
}
