<?php

namespace App\Listeners;

use App\Events\DomainEventPublished;
use App\Jobs\SendWebhookDelivery;
use App\Models\WebhookEndpoint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Para cada endpoint ativo inscrito no evento cria uma entrega (idempotente por endpoint+evento,
 * já que o outbox entrega "pelo menos uma vez") e dispara o envio.
 */
class CreateWebhookDeliveries
{
    public function handle(DomainEventPublished $event): void
    {
        $body = [
            'id' => $event->eventId,
            'type' => $event->type,
            'created_at' => $event->occurredAt->toIso8601String(),
            'data' => $event->payload,
        ];

        WebhookEndpoint::query()->where('active', true)->get()
            ->filter(fn (WebhookEndpoint $endpoint): bool => $endpoint->subscribesTo($event->type))
            ->each(function (WebhookEndpoint $endpoint) use ($event, $body): void {
                $id = (string) Str::uuid7();

                $inserted = DB::table('webhook_deliveries')->insertOrIgnore([
                    'id' => $id,
                    'webhook_endpoint_id' => $endpoint->id,
                    'outbox_event_id' => $event->eventId,
                    'event_type' => $event->type,
                    'payload' => json_encode($body),
                    'status' => 'pending',
                    'attempts' => 0,
                    'next_attempt_at' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                // Depois do commit do outbox; se o job se perder, o varredor reenvia.
                if ($inserted === 1) {
                    SendWebhookDelivery::dispatch($id)->afterCommit();
                }
            });
    }
}
