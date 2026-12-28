<?php

namespace App\Outbox;

use App\Events\DomainEventPublished;
use App\Models\OutboxEvent;
use Illuminate\Contracts\Events\Dispatcher;

final class LaravelEventPublisher implements EventPublisher
{
    public function __construct(private readonly Dispatcher $events) {}

    public function publish(OutboxEvent $event): void
    {
        $this->events->dispatch(new DomainEventPublished(
            eventId: $event->id,
            type: $event->type,
            aggregateType: $event->aggregate_type,
            aggregateId: $event->aggregate_id,
            payload: $event->payload,
            occurredAt: $event->created_at,
            tenantId: $event->tenant_id,
        ));
    }
}
