<?php

namespace Tests;

use App\Enums\ApiPlan;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** Tenant padrão dos testes; o mesmo que a ChargeFactory usa. */
    public static function tenant(): Tenant
    {
        return Tenant::query()->firstOrCreate(['name' => 'Default'], ['plan' => ApiPlan::Pro]);
    }

    /** Autentica as próximas requisições com um token novo do tenant e devolve o token em texto puro. */
    public function withApiKey(?Tenant $tenant = null): string
    {
        $plainText = ($tenant ?? self::tenant())->createToken('test')->plainTextToken;

        // O guard guarda o usuário da requisição anterior; no HTTP real cada requisição começa do zero.
        $this->app?->make('auth')->forgetGuards();
        $this->withToken($plainText);

        return $plainText;
    }
}
