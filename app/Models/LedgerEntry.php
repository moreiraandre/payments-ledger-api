<?php

namespace App\Models;

use App\Enums\EntryDirection;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['ledger_transaction_id', 'account_id', 'direction', 'amount', 'currency'])]
class LedgerEntry extends Model
{
    /**
     * `amount` é sempre inteiro em centavos; nunca float.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'direction' => EntryDirection::class,
            'amount' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<LedgerTransaction, $this>
     */
    public function transaction(): BelongsTo
    {
        return $this->belongsTo(LedgerTransaction::class, 'ledger_transaction_id');
    }

    /**
     * @return BelongsTo<Account, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }
}
