<?php

namespace App\Enums;

enum EntryDirection: string
{
    case Debit = 'debit';
    case Credit = 'credit';

    /** Valor com sinal: débito positivo, crédito negativo (a soma de uma transação é zero). */
    public function sign(): int
    {
        return match ($this) {
            self::Debit => 1,
            self::Credit => -1,
        };
    }
}
