<?php

namespace App\Http\Controllers;

use App\Enums\WebhookDeliveryStatus;
use App\Http\Middleware\AuthenticateApiKey;
use App\Http\Requests\ListWebhookDeliveriesRequest;
use App\Http\Resources\WebhookDeliveryResource;
use App\Http\Responses\ErrorResponse;
use App\Jobs\SendWebhookDelivery;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

class WebhookDeliveryController extends Controller
{
    public function index(ListWebhookDeliveriesRequest $request): AnonymousResourceCollection
    {
        $status = $request->validated('status');
        $endpoint = $request->validated('endpoint_id');

        return WebhookDeliveryResource::collection(
            WebhookDelivery::query()
                ->whereIn('webhook_endpoint_id', WebhookEndpoint::query()->forTenant(AuthenticateApiKey::tenantId($request))->select('id'))
                ->when(is_string($status), fn ($q) => $q->where('status', $status))
                ->when(is_string($endpoint), fn ($q) => $q->where('webhook_endpoint_id', $endpoint))
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->paginate($request->integer('per_page', 15))
                ->withQueryString(),
        );
    }

    public function show(WebhookDelivery $delivery): WebhookDeliveryResource
    {
        return new WebhookDeliveryResource($delivery->load('attemptLog'));
    }

    /** Reenvio manual: leva uma entrega entregue ou em dead-letter de volta para a fila, com tentativas zeradas. */
    public function resend(WebhookDelivery $delivery): JsonResponse
    {
        $resent = DB::transaction(function () use ($delivery): bool {
            $locked = WebhookDelivery::query()->whereKey($delivery->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === WebhookDeliveryStatus::Pending) {
                return false;
            }

            $locked->forceFill([
                'status' => WebhookDeliveryStatus::Pending,
                'attempts' => 0,
                'next_attempt_at' => now(),
                'locked_until' => null,
                'delivered_at' => null,
            ])->save();

            SendWebhookDelivery::dispatch($locked->id)->afterCommit();

            return true;
        });

        if (! $resent) {
            return ErrorResponse::make('delivery_pending', 'The delivery is already queued for sending.', 409);
        }

        return (new WebhookDeliveryResource($delivery->refresh()->load('attemptLog')))->response()->setStatusCode(202);
    }
}
