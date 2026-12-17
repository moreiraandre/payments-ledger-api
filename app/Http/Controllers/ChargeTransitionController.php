<?php

namespace App\Http\Controllers;

use App\Charges\ChargeStateMachine;
use App\Enums\ChargeStatus;
use App\Http\Requests\TransitionChargeRequest;
use App\Http\Resources\ChargeResource;
use App\Http\Resources\ChargeTransitionResource;
use App\Models\Charge;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ChargeTransitionController extends Controller
{
    /** Rota `POST /charges/{charge}/{verbo}`; o estado de destino vem do default da rota. */
    public function store(TransitionChargeRequest $request, Charge $charge, ChargeStateMachine $machine, string $to): ChargeResource
    {
        $reason = $request->validated('reason');

        return new ChargeResource($machine->transition(
            $charge,
            ChargeStatus::from($to),
            is_string($reason) ? $reason : null,
        ));
    }

    public function index(Charge $charge): AnonymousResourceCollection
    {
        return ChargeTransitionResource::collection($charge->transitions()->get());
    }
}
