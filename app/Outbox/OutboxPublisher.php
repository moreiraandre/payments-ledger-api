<?php

namespace App\Outbox;

use App\Enums\OutboxStatus;
use App\Http\Middleware\AssignCorrelationId;
use App\Models\OutboxEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Publica eventos pendentes do outbox exatamente uma vez por evento.
 *
 * A linha é travada com FOR UPDATE SKIP LOCKED: workers concorrentes (job rápido e varredor,
 * várias instâncias) nunca pegam o mesmo evento, e quem chega depois o vê já `published`.
 * A publicação e a marcação acontecem na mesma transação. Se o processo cair no meio, a
 * transação é desfeita e o evento será republicado (pelo menos uma vez); os consumidores
 * deduplicam por `event_id`.
 */
final class OutboxPublisher
{
    public function __construct(private readonly EventPublisher $publisher) {}

    /** Publica um evento específico se ainda estiver pendente. Devolve true se publicou. */
    public function publishById(string $id): bool
    {
        return DB::transaction(function () use ($id): bool {
            $event = OutboxEvent::query()
                ->whereKey($id)
                ->where('status', OutboxStatus::Pending)
                ->lock('for update skip locked')
                ->first();

            return $event !== null && $this->publish($event);
        });
    }

    /** Publica até `$limit` eventos pendentes, do mais antigo ao mais novo. Devolve quantos foram publicados. */
    public function publishPending(int $limit): int
    {
        return DB::transaction(function () use ($limit): int {
            $events = OutboxEvent::query()
                ->where('status', OutboxStatus::Pending)
                ->orderBy('id')
                ->limit($limit)
                ->lock('for update skip locked')
                ->get();

            return $events->filter(fn (OutboxEvent $event): bool => $this->publish($event))->count();
        });
    }

    private function publish(OutboxEvent $event): bool
    {
        try {
            $this->publisher->publish($event);
        } catch (Throwable $e) {
            $attempts = $event->attempts + 1;

            Log::warning('outbox publish failed', [
                'event_id' => $event->id,
                AssignCorrelationId::KEY => $event->correlation_id,
                'attempts' => $attempts,
                'error' => mb_substr($e->getMessage(), 0, 500),
            ]);

            $event->forceFill([
                'attempts' => $attempts,
                'last_error' => mb_substr($e->getMessage(), 0, 1000),
                'status' => $attempts >= config()->integer('outbox.max_attempts') ? OutboxStatus::Failed : OutboxStatus::Pending,
            ])->save();

            return false;
        }

        $event->forceFill(['status' => OutboxStatus::Published, 'published_at' => now()])->save();

        return true;
    }
}
