<?php

namespace App\Http\Controllers;

use App\Http\Requests\ListChargesRequest;
use App\Http\Requests\StoreChargeRequest;
use App\Http\Resources\ChargeResource;
use App\Models\Charge;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ChargeController extends Controller
{
    public function index(ListChargesRequest $request): AnonymousResourceCollection
    {
        $status = $request->validated('status');
        $perPage = $request->integer('per_page', 15);

        $charges = Charge::query()
            ->when(is_string($status), fn ($query) => $query->where('status', $status))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();

        return ChargeResource::collection($charges);
    }

    public function store(StoreChargeRequest $request): JsonResponse
    {
        $charge = Charge::create($request->validated());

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
