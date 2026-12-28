<?php

namespace Tests;

use App\Enums\ApiPlan;
use App\Models\ApiKey;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** Tenant padrão dos testes; o mesmo que a ChargeFactory usa. */
    public static function tenant(): Tenant
    {
        return Tenant::query()->firstOrCreate(['name' => 'Default']);
    }

    /** Autentica as próximas requisições com uma API key nova e a devolve. */
    public function withApiKey(ApiPlan $plan = ApiPlan::Pro, ?Tenant $tenant = null): ApiKey
    {
        $plainText = ApiKey::generatePlainText();
        $apiKey = ApiKey::factory()->create(['tenant_id' => ($tenant ?? self::tenant())->id, 'plan' => $plan, 'key_hash' => ApiKey::hash($plainText)]);

        $this->withToken($plainText);

        return $apiKey;
    }
}
