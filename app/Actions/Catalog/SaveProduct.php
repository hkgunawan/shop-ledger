<?php

namespace App\Actions\Catalog;

use App\Enums\Ability;
use App\Enums\StockMovementType;
use App\Models\Product;
use App\Models\User;
use App\Services\Inventory;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;
use Throwable;

/**
 * Creates or updates a product. Stock is not a form field: a new product
 * may get an opening stock (booked as a stock movement); after that, stock
 * only changes through purchases, sales, returns and stock counts.
 *
 * Photos must be real images (checked by their content, not their name),
 * are stored under a random name that always ends in an image extension,
 * and the old photo is removed once the new one is saved.
 */
final class SaveProduct
{
    private const IMAGE_EXTENSIONS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    public function __construct(private readonly Inventory $inventory) {}

    /**
     * @param  array<string, mixed>  $input
     */
    public function handle(User $by, ?Product $product, array $input, ?UploadedFile $image = null): Product
    {
        Gate::forUser($by)->authorize(Ability::ManageCatalog->value);

        $creating = $product === null;

        /** @var array{category_id: int, name: string, sku: string|null, unit: string, description: string|null, retail_price: int, trader_price: int, credit_price: int, min_stock: int, opening_quantity?: int|null, opening_unit_cost?: int|null, opening_expires_on?: string|null} $data */
        $data = Validator::make($input + ['image' => $image], [
            'category_id' => ['required', 'integer', Rule::exists('categories', 'id')],
            'name' => ['required', 'string', 'max:255'],
            'sku' => ['nullable', 'string', 'max:50', Rule::unique('products', 'sku')->ignore($product?->id)],
            'unit' => ['required', 'string', 'max:20'],
            'description' => ['nullable', 'string', 'max:2000'],
            'retail_price' => ['required', 'integer', 'min:0', 'max:10000000000'],
            'trader_price' => ['required', 'integer', 'min:0', 'max:10000000000'],
            'credit_price' => ['required', 'integer', 'min:0', 'max:10000000000'],
            'min_stock' => ['required', 'integer', 'min:0', 'max:100000000'],
            'opening_quantity' => $creating ? ['nullable', 'integer', 'min:0', 'max:100000000'] : ['prohibited'],
            'opening_unit_cost' => $creating ? ['nullable', 'required_unless:opening_quantity,null,0', 'integer', 'min:0', 'max:10000000000'] : ['prohibited'],
            'opening_expires_on' => $creating ? ['nullable', 'date_format:Y-m-d', 'after:today'] : ['prohibited'],
            'image' => ['nullable', File::image()->types(['jpg', 'jpeg', 'png', 'webp'])->max(2 * 1024)],
        ])->validate();

        $newImagePath = $image === null ? null : $this->storeImage($image);

        try {
            return DB::transaction(function () use ($by, $product, $data, $newImagePath, $creating): Product {
                $product ??= new Product;
                $product->fill([
                    'category_id' => $data['category_id'],
                    'name' => $data['name'],
                    'sku' => ($data['sku'] ?? '') === '' ? null : $data['sku'],
                    'unit' => $data['unit'],
                    'description' => $data['description'] ?? null,
                    'retail_price' => $data['retail_price'],
                    'trader_price' => $data['trader_price'],
                    'credit_price' => $data['credit_price'],
                    'min_stock' => $data['min_stock'],
                ]);

                if ($newImagePath !== null) {
                    $oldPath = $product->image_path;
                    $product->image_path = $newImagePath;

                    if ($oldPath !== null) {
                        DB::afterCommit(fn () => Storage::disk('public')->delete($oldPath));
                    }
                }

                $product->save();

                $openingQuantity = (int) ($data['opening_quantity'] ?? 0);

                if ($creating && $openingQuantity > 0) {
                    $this->inventory->receive(
                        $product,
                        $openingQuantity,
                        (int) ($data['opening_unit_cost'] ?? 0),
                        StockMovementType::Opening,
                        CarbonImmutable::today(),
                        $by,
                        expiresOn: isset($data['opening_expires_on']) ? CarbonImmutable::parse($data['opening_expires_on'])->startOfDay() : null,
                    );
                }

                return $product;
            });
        } catch (Throwable $e) {
            // Nothing was saved, so the new photo must not stay behind either.
            if ($newImagePath !== null) {
                Storage::disk('public')->delete($newImagePath);
            }

            throw $e;
        }
    }

    /**
     * The extension comes from the checked content type, never from the
     * uploaded name, so a stored file can never end in ".php".
     */
    private function storeImage(UploadedFile $image): string
    {
        $extension = self::IMAGE_EXTENSIONS[$image->getMimeType()] ?? 'jpg';

        return (string) $image->storeAs('products', Str::random(40).'.'.$extension, 'public');
    }
}
