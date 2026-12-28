<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken as SanctumPersonalAccessToken;

/** Token do Sanctum (a "API key" do tenant) com id UUID. */
class PersonalAccessToken extends SanctumPersonalAccessToken
{
    use HasUuids;

    /**
     * No formato `id|segredo`, um id que não é UUID faria o PostgreSQL falhar (500 em vez de 401).
     *
     * @param  string  $token
     */
    public static function findToken($token): ?static
    {
        if (str_contains($token, '|') && ! Str::isUuid(Str::before($token, '|'))) {
            return null;
        }

        return parent::findToken($token);
    }
}
