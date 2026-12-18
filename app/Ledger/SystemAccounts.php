<?php

namespace App\Ledger;

use App\Enums\AccountType;
use App\Models\Account;
use Illuminate\Support\Str;

/**
 * Contas do próprio sistema (uma por moeda), criadas sob demanda e de forma segura
 * para concorrência (INSERT ... ON CONFLICT DO NOTHING no código único).
 */
final class SystemAccounts
{
    /** Valores a receber do PSP/adquirente (ativo). */
    public function pspReceivable(string $currency): Account
    {
        return $this->ensure('psp_receivable', 'PSP receivable', AccountType::Asset, $currency);
    }

    /** Receita de cobranças (receita). */
    public function chargeRevenue(string $currency): Account
    {
        return $this->ensure('charge_revenue', 'Charge revenue', AccountType::Revenue, $currency);
    }

    private function ensure(string $slug, string $name, AccountType $type, string $currency): Account
    {
        $code = "{$slug}_{$currency}";

        Account::query()->insertOrIgnore([[
            'id' => strtolower((string) Str::ulid()),
            'code' => $code,
            'name' => "{$name} ({$currency})",
            'type' => $type->value,
            'currency' => $currency,
            'balance' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]]);

        return Account::query()->where('code', $code)->firstOrFail();
    }
}
