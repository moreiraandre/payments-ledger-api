<?php

namespace App\Jobs;

use App\Outbox\OutboxPublisher;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Caminho rápido: publica um evento logo depois do commit. É seguro rodar mais de uma vez
 * (ou nunca): o varredor `outbox:publish` garante a publicação.
 */
class PublishOutboxEvent implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public readonly string $eventId)
    {
        $this->onQueue(config()->string('outbox.queue'));
    }

    public function handle(OutboxPublisher $publisher): void
    {
        $publisher->publishById($this->eventId);
    }
}
