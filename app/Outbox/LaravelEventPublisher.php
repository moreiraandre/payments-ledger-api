<?php

namespace App\Outbox;

use App\Events\DomainEventPublished;
use App\Http\Middleware\AssignCorrelationId;
use App\Models\OutboxEvent;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Log;

final class LaravelEventPublisher implements EventPublisher
{
    public function __construct(private readonly Dispatcher $events) {}

    public function publish(OutboxEvent $event): void
    {
        // O correlation id é o da requisição que gerou o evento, e não o de quem está publicando.
        Context::scope(function () use ($event): void {
            $this->events->dispatch(new DomainEventPublished(
                eventId: $event->id,
                type: $event->type,
                aggregateType: $event->aggregate_type,
                aggregateId: $event->aggregate_id,
                payload: $event->payload,
                occurredAt: $event->created_at,
                tenantId: $event->tenant_id,
            ));
            Log::info('outbox event published', ['type' => $event->type, 'event_id' => $event->id]);
        }, [AssignCorrelationId::KEY => $event->correlation_id]);
    }
}
