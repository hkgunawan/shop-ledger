<?php

namespace Database\Factories;

use App\Enums\Role;
use App\Enums\StockMovementType;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use App\Services\Inventory;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    /**
     * A product with no stock. Use withStock() to give it some: that goes
     * through the inventory, so the stock card has an opening line.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $retail = fake()->numberBetween(5, 500) * 1000;

        return [
            'category_id' => Category::factory(),
            'name' => ucfirst(fake()->word()).' '.fake()->word().' '.fake()->numberBetween(1, 50).' kg',
            'sku' => null,
            'unit' => 'pcs',
            'description' => null,
            'retail_price' => $retail,
            'trader_price' => intdiv($retail * 9, 1000) * 100,
            'credit_price' => intdiv($retail * 11, 1000) * 100,
            'stock' => 0,
            'average_cost' => '0.0000',
            'min_stock' => 0,
            'image_path' => null,
            'archived_at' => null,
        ];
    }

    public function prices(int $retail, int $trader, int $credit): static
    {
        return $this->state([
            'retail_price' => $retail,
            'trader_price' => $trader,
            'credit_price' => $credit,
        ]);
    }

    public function withStock(int $quantity, int $unitCost, ?User $by = null): static
    {
        return $this->afterCreating(function (Product $product) use ($quantity, $unitCost, $by): void {
            $by ??= User::query()->where('role', Role::Owner)->first() ?? User::factory()->owner()->create();

            app(Inventory::class)->receive(
                $product,
                $quantity,
                $unitCost,
                StockMovementType::Opening,
                CarbonImmutable::today(),
                $by,
            );
        });
    }

    public function archived(): static
    {
        return $this->state(['archived_at' => now()]);
    }
}
