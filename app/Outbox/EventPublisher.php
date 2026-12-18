<?php

namespace App\Outbox;

use App\Models\OutboxEvent;

interface EventPublisher
{
    /** Entrega o evento ao barramento. Deve lançar exceção se não conseguir. */
    public function publish(OutboxEvent $event): void;
}
