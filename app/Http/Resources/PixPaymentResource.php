<?php

namespace App\Http\Resources;

use App\Models\PixPayment;
use App\Pix\QrCode;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin PixPayment
 */
class PixPaymentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'charge_id' => $this->charge_id,
            'simulated' => true,
            'txid' => $this->txid,
            'amount' => $this->amount,
            'status' => $this->status->value,
            'brcode' => $this->brcode,
            'qr_code' => QrCode::dataUri($this->brcode),
            'expires_at' => $this->expires_at->toIso8601String(),
            'paid_at' => $this->paid_at?->toIso8601String(),
            'end_to_end_id' => $this->end_to_end_id,
        ];
    }
}
