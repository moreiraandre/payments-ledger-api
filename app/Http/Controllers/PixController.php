<?php

namespace App\Http\Controllers;

use App\Http\Requests\PixCallbackRequest;
use App\Http\Resources\PixPaymentResource;
use App\Models\Charge;
use App\Models\PixPayment;
use App\Pix\Exceptions\PixException;
use App\Pix\PixService;

/** Pix SIMULADO: sem PSP real. Veja docs/pix.md. */
class PixController extends Controller
{
    public function store(Charge $charge, PixService $pix): PixPaymentResource
    {
        // 201 na primeira geração (model recém-criado), 200 quando devolve o Pix já existente.
        return new PixPaymentResource($pix->create($charge));
    }

    public function show(Charge $charge): PixPaymentResource
    {
        return new PixPaymentResource(
            PixPayment::query()->where('charge_id', $charge->id)->first()
                ?? throw new PixException('pix_not_found', 'This charge has no Pix payment yet.', 404),
        );
    }

    public function simulatePayment(Charge $charge, PixService $pix): PixPaymentResource
    {
        return new PixPaymentResource($pix->simulatePayment($charge));
    }

    /** Callback do "PSP": confirma o pagamento pelo txid. */
    public function callback(PixCallbackRequest $request, PixService $pix): PixPaymentResource
    {
        /** @var array{txid: string, amount: int, end_to_end_id: string} $data */
        $data = $request->validated();

        return new PixPaymentResource($pix->confirm($data['txid'], $data['amount'], $data['end_to_end_id']));
    }
}
