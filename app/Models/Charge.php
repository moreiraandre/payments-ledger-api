<?php

namespace App\Models;

use App\Enums\ChargeStatus;
use App\Models\Concerns\BelongsToTenant;
use Database\Factories\ChargeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $tenant_id
 * @property int $amount
 * @property string $currency
 * @property string|null $description
 * @property ChargeStatus $status
 * @property array<string, mixed>|null $metadata
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['tenant_id', 'amount', 'currency', 'description', 'status', 'metadata'])]
class Charge extends Model
{
    /** @use HasFactory<ChargeFactory> */
    use BelongsToTenant, HasFactory;

    /** @var array<string, mixed> */
    protected $attributes = [
        'status' => ChargeStatus::Pending->value,
    ];

    /**
     * `amount` é inteiro em centavos; nunca float.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'status' => ChargeStatus::class,
            'metadata' => 'array',
        ];
    }

    /**
     * @return HasOne<PixPayment, $this>
     */
    public function pixPayment(): HasOne
    {
        return $this->hasOne(PixPayment::class);
    }

    /**
     * @return HasMany<ChargeTransition, $this>
     */
    public function transitions(): HasMany
    {
        return $this->hasMany(ChargeTransition::class)->orderBy('id');
    }
}
