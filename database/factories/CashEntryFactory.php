<?php

namespace Database\Factories;

use App\Enums\CashEntryKind;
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
            'kind' => CashEntryKind::Expense,
            'amount' => fake()->numberBetween(1, 100) * 10_000,
            'description' => fake()->sentence(3),
        ];
    }

    public function kind(CashEntryKind $kind): static
    {
        return $this->state(['kind' => $kind]);
    }
}
