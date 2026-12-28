<?php

namespace Database\Factories;

use App\Enums\ApiPlan;
use App\Models\ApiKey;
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
            'client_name' => fake()->company(),
            'plan' => ApiPlan::Pro,
            'key_hash' => ApiKey::hash(ApiKey::generatePlainText()),
        ];
    }
}
