<?php

namespace App\Webhooks;

use App\Enums\WebhookDeliveryStatus;
use App\Http\Middleware\AssignCorrelationId;
use App\Models\WebhookDelivery;
use App\Models\WebhookDeliveryAttempt;
use App\Models\WebhookEndpoint;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Keepsuit\LaravelOpenTelemetry\Facades\Meter;
use Throwable;

/**
 * Executa UMA tentativa de entrega. O reagendamento (backoff exponencial) e o dead-letter
 * são decididos aqui; quem chama (job ou varredor) só precisa informar o id.
 */
final class WebhookSender
{
    public function __construct(private readonly WebhookSigner $signer, private readonly UrlGuard $guard) {}

    public function send(string $deliveryId): void
    {
        if (! $this->claim($deliveryId)) {
            return; // já entregue, em andamento por outro worker, ou ainda não vencida
        }

        $delivery = WebhookDelivery::query()->findOrFail($deliveryId);

        // Job, varredor ou reenvio manual: os logs da tentativa levam o correlation id da origem.
        Context::scope(
            fn () => $this->attempt($delivery),
            [AssignCorrelationId::KEY => $delivery->correlation_id],
        );
    }

    private function attempt(WebhookDelivery $delivery): void
    {
        $endpoint = WebhookEndpoint::query()->findOrFail($delivery->webhook_endpoint_id);

        $startedAt = hrtime(true);
        $status = null;
        $responseBody = null;
        $error = null;

        try {
            if (! $endpoint->active) {
                throw new \RuntimeException('Webhook endpoint is disabled.');
            }

            $this->guard->assertSafe($endpoint->url);

            $body = (string) json_encode($delivery->payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            $timestamp = time();

            $response = Http::timeout(config()->integer('webhooks.timeout'))
                ->withOptions(['allow_redirects' => false])
                ->withHeaders([
                    'Webhook-Id' => $delivery->outbox_event_id,
                    'Webhook-Event' => $delivery->event_type,
                    'Webhook-Timestamp' => (string) $timestamp,
                    'Webhook-Signature' => $this->signer->header($endpoint->secret, $timestamp, $body),
                    'User-Agent' => 'payments-ledger-api-webhooks/1',
                    ...($delivery->correlation_id === null ? [] : [AssignCorrelationId::HEADER => $delivery->correlation_id]),
                ])
                ->withBody($body, 'application/json')
                ->post($endpoint->url);

            $status = $response->status();
            $responseBody = mb_substr($response->body(), 0, 1000);

            if (! $response->successful()) {
                $error = "Non-2xx response ({$status}).";
            }
        } catch (ConnectionException $e) {
            $error = 'Connection failed: '.mb_substr($e->getMessage(), 0, 400);
        } catch (Throwable $e) {
            $error = mb_substr($e->getMessage(), 0, 500);
        }

        $durationMs = (int) ((hrtime(true) - $startedAt) / 1_000_000);

        DB::transaction(function () use ($delivery, $status, $responseBody, $error, $durationMs, $endpoint): void {
            WebhookDeliveryAttempt::query()->create([
                'webhook_delivery_id' => $delivery->id,
                'number' => WebhookDeliveryAttempt::query()->where('webhook_delivery_id', $delivery->id)->count() + 1,
                'response_status' => $status,
                'response_body' => $responseBody,
                'error' => $error,
                'duration_ms' => $durationMs,
                'created_at' => now(),
            ]);

            $attempts = $delivery->attempts + 1;

            if ($error === null) {
                $delivery->forceFill([
                    'status' => WebhookDeliveryStatus::Delivered,
                    'attempts' => $attempts,
                    'delivered_at' => now(),
                    'next_attempt_at' => null,
                    'locked_until' => null,
                ])->save();

                return;
            }

            $exhausted = $attempts >= config()->integer('webhooks.max_attempts') || ! $endpoint->active;

            $delivery->forceFill([
                'status' => $exhausted ? WebhookDeliveryStatus::Dead : WebhookDeliveryStatus::Pending,
                'attempts' => $attempts,
                'next_attempt_at' => $exhausted ? null : now()->addSeconds($this->backoff($attempts)),
                'locked_until' => null,
            ])->save();
        });

        $outcome = match ($delivery->status) {
            WebhookDeliveryStatus::Delivered => 'delivered',
            WebhookDeliveryStatus::Dead => 'dead',
            WebhookDeliveryStatus::Pending => 'retry',
        };

        Log::log($error === null ? 'info' : 'warning', 'webhook delivery attempt', [
            'delivery_id' => $delivery->id,
            'event_type' => $delivery->event_type,
            'attempt' => $delivery->attempts,
            'outcome' => $outcome,
            'response_status' => $status,
            'duration_ms' => $durationMs,
            'error' => $error,
        ]);
        Meter::counter('webhook.delivery.attempts')->add(1, ['outcome' => $outcome]);
    }

    /** Espera, em segundos, depois da falha de número `$attempt` (1, 2, 3...). */
    public function backoff(int $attempt): int
    {
        $seconds = config()->integer('webhooks.backoff_base') * (2 ** max(0, $attempt - 1));

        return min($seconds, config()->integer('webhooks.backoff_max'));
    }

    /**
     * Reserva atômica: só um worker por vez envia uma entrega, mesmo que o job e o varredor
     * a disparem juntos. A reserva expira sozinha se o worker morrer.
     */
    private function claim(string $deliveryId): bool
    {
        $now = now();

        return WebhookDelivery::query()
            ->whereKey($deliveryId)
            ->where('status', WebhookDeliveryStatus::Pending->value)
            ->where('next_attempt_at', '<=', $now)
            ->where(fn ($q) => $q->whereNull('locked_until')->orWhere('locked_until', '<', $now))
            ->update(['locked_until' => $now->copy()->addSeconds(config()->integer('webhooks.lease_seconds'))]) === 1;
    }
}
