<?php

namespace App\Http\Controllers;

use App\Enums\ChargeStatus;
use App\Http\Middleware\AuthenticateApiKey;
use App\Http\Requests\ListChargesRequest;
use App\Http\Requests\StoreChargeRequest;
use App\Http\Resources\ChargeResource;
use App\Models\Charge;
use App\Models\ChargeTransition;
use App\Outbox\OutboxRecorder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

class ChargeController extends Controller
{
    public function index(ListChargesRequest $request): AnonymousResourceCollection
    {
        $status = $request->validated('status');
        $perPage = $request->integer('per_page', 15);

        $charges = Charge::query()
            ->forTenant(AuthenticateApiKey::tenantId($request))
            ->when(is_string($status), fn ($query) => $query->where('status', $status))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();

        return ChargeResource::collection($charges);
    }

    public function store(StoreChargeRequest $request, OutboxRecorder $outbox): JsonResponse
    {
        $charge = DB::transaction(function () use ($request, $outbox): Charge {
            $charge = Charge::create([
                ...$request->validated(),
                'tenant_id' => AuthenticateApiKey::tenantId($request),
            ]);

            ChargeTransition::create([
                'charge_id' => $charge->id,
                'from_status' => null,
                'to_status' => ChargeStatus::Pending,
                'created_at' => now(),
            ]);

            $outbox->recordChargeEvent($charge, null, ChargeStatus::Pending);

            return $charge;
        });

        return (new ChargeResource($charge->refresh()))
            ->response()
            ->setStatusCode(201)
            ->header('Location', url('/charges/'.$charge->id));
    }

    public function show(Charge $charge): ChargeResource
    {
        return new ChargeResource($charge);
    }
}
