<?php

namespace App\Http\Resources;

use App\Models\WebhookDelivery;
use App\Models\WebhookDeliveryAttempt;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin WebhookDelivery
 */
class WebhookDeliveryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'webhook_endpoint_id' => $this->webhook_endpoint_id,
            'event_id' => $this->outbox_event_id,
            'event_type' => $this->event_type,
            'status' => $this->status->value,
            'attempts' => $this->attempts,
            'next_attempt_at' => $this->next_attempt_at?->toIso8601String(),
            'delivered_at' => $this->delivered_at?->toIso8601String(),
            'created_at' => $this->created_at->toIso8601String(),
            'attempt_log' => $this->whenLoaded('attemptLog', fn () => $this->attemptLog->map(fn (WebhookDeliveryAttempt $a): array => [
                'number' => $a->number,
                'response_status' => $a->response_status,
                'response_body' => $a->response_body,
                'error' => $a->error,
                'duration_ms' => $a->duration_ms,
                'created_at' => $a->created_at->toIso8601String(),
            ])->all()),
        ];
    }
}
