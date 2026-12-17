<?php

namespace App\Models;

use App\Enums\AccountType;
use Database\Factories\AccountFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['code', 'name', 'type', 'currency'])]
class Account extends Model
{
    /** @use HasFactory<AccountFactory> */
    use HasFactory, HasUlids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => AccountType::class,
            'balance' => 'integer',
        ];
    }

    /**
     * @return HasMany<LedgerEntry, $this>
     */
    public function entries(): HasMany
    {
        return $this->hasMany(LedgerEntry::class);
    }

    /**
     * Saldo recalculado a partir das entradas (débitos - créditos), em centavos.
     * Deve ser sempre igual ao saldo materializado em `balance`.
     */
    public function computedBalance(): int
    {
        $total = $this->entries()
            ->selectRaw("COALESCE(SUM(CASE direction WHEN 'debit' THEN amount ELSE -amount END), 0) AS total")
            ->value('total');

        return is_numeric($total) ? (int) $total : 0;
    }
}
