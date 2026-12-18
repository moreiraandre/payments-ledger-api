<?php

namespace App\Console\Commands;

use App\Enums\WebhookDeliveryStatus;
use App\Jobs\SendWebhookDelivery;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('webhooks:dispatch-due')]
#[Description('Dispara entregas de webhook pendentes cujo horário (retry/backoff) já venceu')]
class DispatchDueWebhooks extends Command
{
    public function handle(): int
    {
        $now = now();

        $ids = DB::table('webhook_deliveries')
            ->where('status', WebhookDeliveryStatus::Pending->value)
            ->where('next_attempt_at', '<=', $now)
            ->where(fn ($q) => $q->whereNull('locked_until')->orWhere('locked_until', '<', $now))
            ->orderBy('next_attempt_at')
            ->limit(config()->integer('webhooks.batch_size'))
            ->pluck('id');

        foreach ($ids as $id) {
            if (is_string($id)) {
                SendWebhookDelivery::dispatch($id);
            }
        }

        $this->info("Dispatched {$ids->count()} webhook deliveries.");

        return self::SUCCESS;
    }
}
