<?php

namespace App\Ledger;

use App\Enums\EntryDirection;

final readonly class NewEntry
{
    public function __construct(
        public string $accountId,
        public EntryDirection $direction,
        public int $amount,
    ) {}

    public static function debit(string $accountId, int $amount): self
    {
        return new self($accountId, EntryDirection::Debit, $amount);
    }

    public static function credit(string $accountId, int $amount): self
    {
        return new self($accountId, EntryDirection::Credit, $amount);
    }

    /** Valor com sinal: débito positivo, crédito negativo. */
    public function signedAmount(): int
    {
        return $this->direction->sign() * $this->amount;
    }
}
