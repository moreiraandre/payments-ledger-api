<?php

namespace App\Events;

use Illuminate\Support\Carbon;

/**
 * Evento de domínio já publicado pelo outbox. Os consumidores (ex.: webhooks) escutam este
 * evento e devem deduplicar por `eventId`: a entrega é "pelo menos uma vez".
 */
final readonly class DomainEventPublished
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public string $eventId,
        public string $type,
        public string $aggregateType,
        public string $aggregateId,
        public array $payload,
        public Carbon $occurredAt,
        public string $tenantId,
    ) {}
}
