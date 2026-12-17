<?php

namespace App\Models;

use App\Enums\ChargeStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Linha do histórico de uma cobrança. Append-only (trigger no banco).
 *
 * @property int $id
 * @property string $charge_id
 * @property ChargeStatus|null $from_status
 * @property ChargeStatus $to_status
 * @property string|null $ledger_transaction_id
 * @property string|null $reason
 * @property Carbon $created_at
 */
#[Fillable(['charge_id', 'from_status', 'to_status', 'ledger_transaction_id', 'reason', 'created_at'])]
class ChargeTransition extends Model
{
    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'from_status' => ChargeStatus::class,
            'to_status' => ChargeStatus::class,
        ];
    }
}
