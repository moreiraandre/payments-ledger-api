<?php

namespace App\Listeners;

use App\Enums\WebhookDeliveryStatus;
use App\Events\DomainEventPublished;
use App\Http\Middleware\AssignCorrelationId;
use App\Jobs\SendWebhookDelivery;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Para cada endpoint ativo do tenant dono do evento inscrito no evento cria uma entrega (idempotente por endpoint+evento,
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

        WebhookEndpoint::query()->forTenant($event->tenantId)->where('active', true)->get()
            ->filter(fn (WebhookEndpoint $endpoint): bool => $endpoint->subscribesTo($event->type))
            ->each(function (WebhookEndpoint $endpoint) use ($event, $body): void {
                try {
                    // Savepoint: no PostgreSQL uma violação dentro da transação do outbox a abortaria inteira.
                    $delivery = DB::transaction(fn (): WebhookDelivery => WebhookDelivery::query()->create([
                        'id' => (string) Str::uuid7(),
                        'webhook_endpoint_id' => $endpoint->id,
                        'outbox_event_id' => $event->eventId,
                        'correlation_id' => Context::get(AssignCorrelationId::KEY),
                        'event_type' => $event->type,
                        'payload' => $body,
                        'status' => WebhookDeliveryStatus::Pending,
                        'attempts' => 0,
                        'next_attempt_at' => now(),
                    ]));
                } catch (UniqueConstraintViolationException) {
                    // Só o duplicado esperado (endpoint + evento) é ignorado: o outbox entrega "pelo menos
                    // uma vez". Qualquer outro erro (FK, CHECK, conexão) sobe e faz o outbox tentar de novo.
                    return;
                }

                // Depois do commit do outbox; se o job se perder, o varredor reenvia.
                SendWebhookDelivery::dispatch($delivery->id)->afterCommit();
            });
    }
}
