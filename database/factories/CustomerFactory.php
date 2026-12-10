<?php

namespace Database\Factories;

use App\Models\Customer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Customer>
 */
class CustomerFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->company(),
            'phone' => fake()->numerify('08##########'),
            'address' => fake()->streetAddress(),
            'notes' => null,
            'is_trader' => false,
            'archived_at' => null,
        ];
    }

    /** A trader who resells: pays the trader price for cash. */
    public function trader(): static
    {
        return $this->state(['is_trader' => true]);
    }

    public function archived(): static
    {
        return $this->state(['archived_at' => now()]);
    }
}
