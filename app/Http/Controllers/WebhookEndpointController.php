<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreWebhookEndpointRequest;
use App\Http\Resources\WebhookEndpointResource;
use App\Models\WebhookEndpoint;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

class WebhookEndpointController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return WebhookEndpointResource::collection(WebhookEndpoint::query()->orderBy('created_at')->orderBy('id')->get());
    }

    public function store(StoreWebhookEndpointRequest $request): JsonResponse
    {
        /** @var list<string> $events */
        $events = $request->validated('events') ?? ['*'];
        $secret = 'whsec_'.bin2hex(random_bytes(24));

        $endpoint = WebhookEndpoint::query()->create([
            'id' => (string) Str::uuid7(),
            'url' => $request->validated('url'),
            'secret' => $secret,
            'events' => $events,
            'active' => true,
        ]);

        // O segredo só é mostrado agora; guarde-o para validar as assinaturas.
        return response()->json(
            ['data' => [...(new WebhookEndpointResource($endpoint))->resolve($request), 'secret' => $secret]],
            201,
            ['Location' => url("/webhook-endpoints/{$endpoint->id}")],
        );
    }

    public function destroy(WebhookEndpoint $endpoint): Response
    {
        $endpoint->delete();

        return response()->noContent();
    }
}
