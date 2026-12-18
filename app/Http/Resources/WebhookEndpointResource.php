<?php

namespace App\Http\Resources;

use App\Models\WebhookEndpoint;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * O segredo nunca aparece aqui; ele só é devolvido uma vez, na criação, em `meta.secret`
 * (via `additional()` no controller).
 *
 * @mixin WebhookEndpoint
 */
class WebhookEndpointResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'url' => $this->url,
            'events' => $this->events,
            'active' => $this->active,
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }

    /** Na criação o Laravel já responde 201; aqui acrescentamos o `Location`. */
    public function withResponse(Request $request, JsonResponse $response): void
    {
        if ($this->wasRecentlyCreated) {
            $response->header('Location', url("/webhook-endpoints/{$this->id}"));
        }
    }
}
