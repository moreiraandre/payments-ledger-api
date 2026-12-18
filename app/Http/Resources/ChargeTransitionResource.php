<?php

namespace App\Http\Resources;

use App\Models\ChargeTransition;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ChargeTransition
 */
class ChargeTransitionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'from' => $this->from_status?->value,
            'to' => $this->to_status->value,
            'ledger_transaction_id' => $this->ledger_transaction_id,
            'reason' => $this->reason,
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
