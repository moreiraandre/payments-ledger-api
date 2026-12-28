<?php

namespace Database\Factories;

use App\Enums\ApiPlan;
use App\Models\ApiKey;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ApiKey>
 */
class ApiKeyFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'plan' => ApiPlan::Pro,
            'key_hash' => ApiKey::hash(ApiKey::generatePlainText()),
        ];
    }
}
