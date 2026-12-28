<?php

namespace App\Http\Controllers;

use App\Http\Middleware\AuthenticateApiKey;
use App\Http\Requests\StoreWebhookEndpointRequest;
use App\Http\Resources\WebhookEndpointResource;
use App\Models\WebhookEndpoint;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

class WebhookEndpointController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        return WebhookEndpointResource::collection(
            WebhookEndpoint::query()
                ->forTenant(AuthenticateApiKey::tenantId($request))
                ->orderBy('created_at')
                ->orderBy('id')
                ->get(),
        );
    }

    public function store(StoreWebhookEndpointRequest $request): WebhookEndpointResource
    {
        /** @var list<string> $events */
        $events = $request->validated('events') ?? ['*'];
        $secret = 'whsec_'.bin2hex(random_bytes(24));

        $endpoint = WebhookEndpoint::query()->create([
            'id' => (string) Str::uuid7(),
            'tenant_id' => AuthenticateApiKey::tenantId($request),
            'url' => $request->validated('url'),
            'secret' => $secret,
            'events' => $events,
            'active' => true,
        ]);

        // O segredo só é mostrado agora; guarde-o para validar as assinaturas.
        return (new WebhookEndpointResource($endpoint))->additional(['meta' => ['secret' => $secret]]);
    }

    public function destroy(WebhookEndpoint $endpoint): Response
    {
        $endpoint->delete();

        return response()->noContent();
    }
}
