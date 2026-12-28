<?php

namespace App\Models;

use App\Enums\PixPaymentStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Pix SIMULADO de uma cobrança (sem PSP real).
 *
 * @property string $id
 * @property string $charge_id
 * @property string $txid
 * @property int $amount
 * @property string $brcode
 * @property PixPaymentStatus $status
 * @property Carbon $expires_at
 * @property Carbon|null $paid_at
 * @property string|null $end_to_end_id
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class PixPayment extends Model
{
    use HasUuids;

    /** @var list<string> */
    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'status' => PixPaymentStatus::class,
            'expires_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Charge, $this>
     */
    public function charge(): BelongsTo
    {
        return $this->belongsTo(Charge::class);
    }

    public function isExpired(): bool
    {
        return $this->status === PixPaymentStatus::Pending && $this->expires_at->isPast();
    }
}
