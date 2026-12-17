<?php

namespace Database\Factories;

use App\Enums\ChargeStatus;
use App\Models\Charge;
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
            'amount' => fake()->numberBetween(100, 500_000),
            'currency' => 'BRL',
            'description' => fake()->sentence(3),
            'status' => ChargeStatus::Pending,
            'metadata' => null,
        ];
    }
}
