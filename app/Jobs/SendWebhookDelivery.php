<?php

namespace App\Jobs;

use App\Webhooks\WebhookSender;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Uma tentativa de entrega. Retries são agendados pelo próprio `WebhookSender` (backoff no banco),
 * e o varredor `webhooks:dispatch-due` os redispara; por isso `tries = 1`.
 */
class SendWebhookDelivery implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public readonly string $deliveryId)
    {
        $this->onQueue(config()->string('webhooks.queue'));
    }

    public function handle(WebhookSender $sender): void
    {
        $sender->send($this->deliveryId);
    }
}
