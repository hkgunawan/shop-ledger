<?php

namespace Database\Factories;

use App\Enums\CashDirection;
use App\Models\CashEntry;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CashEntry>
 */
class CashEntryFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->owner(),
            'occurred_on' => CarbonImmutable::today(),
            'direction' => CashDirection::Out,
            'amount' => fake()->numberBetween(1, 100) * 10_000,
            'description' => fake()->sentence(3),
        ];
    }

    public function in(): static
    {
        return $this->state(['direction' => CashDirection::In]);
    }

    public function out(): static
    {
        return $this->state(['direction' => CashDirection::Out]);
    }
}
