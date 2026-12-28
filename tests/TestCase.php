<?php

namespace Tests;

use App\Enums\ApiPlan;
use App\Models\ApiKey;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** Autentica as próximas requisições com uma API key nova e a devolve. */
    public function withApiKey(ApiPlan $plan = ApiPlan::Pro): ApiKey
    {
        $plainText = ApiKey::generatePlainText();
        $apiKey = ApiKey::factory()->create(['plan' => $plan, 'key_hash' => ApiKey::hash($plainText)]);

        $this->withToken($plainText);

        return $apiKey;
    }
}
