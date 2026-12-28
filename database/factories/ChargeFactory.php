<?php

namespace Database\Factories;

use App\Enums\ApiPlan;
use App\Enums\ChargeStatus;
use App\Models\Charge;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Charge>
 */
class ChargeFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => fn (): string => Tenant::query()->firstOrCreate(['name' => 'Default'], ['plan' => ApiPlan::Pro])->id,
            'amount' => fake()->numberBetween(100, 500_000),
            'currency' => 'BRL',
            'description' => fake()->sentence(3),
            'status' => ChargeStatus::Pending,
            'metadata' => null,
        ];
    }
}
