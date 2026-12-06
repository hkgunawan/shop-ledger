<?php

use App\Actions\Catalog\SaveProduct;
use App\Enums\StockMovementType;
use App\Models\Category;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');
    $this->admin = admin();
    $this->category = Category::factory()->create();
    $this->input = fn (array $overrides = []): array => $overrides + [
        'category_id' => $this->category->id,
        'name' => 'Urea fertiliser 50 kg',
        'sku' => 'UREA-50',
        'unit' => 'sack',
        'description' => null,
        'retail_price' => 350_000,
        'trader_price' => 340_000,
        'credit_price' => 365_000,
        'min_stock' => 5,
    ];
});

test('an admin can add a product with opening stock, booked on the stock card', function () {
    $product = app(SaveProduct::class)->handle($this->admin, null, ($this->input)(['opening_quantity' => 12, 'opening_unit_cost' => 300_000]));

    expect($product->stock)->toBe(12)
        ->and($product->average_cost)->toBe('300000.0000')
        ->and($product->stockMovements()->sole()->type)->toBe(StockMovementType::Opening);
});

test('a product without opening stock starts at zero', function () {
    $product = app(SaveProduct::class)->handle($this->admin, null, ($this->input)());

    expect($product->refresh()->stock)->toBe(0)
        ->and($product->stockMovements()->count())->toBe(0);
});

test('stock cannot be typed in when editing a product', function () {
    $product = app(SaveProduct::class)->handle($this->admin, null, ($this->input)());

    expect(validationErrors(fn () => app(SaveProduct::class)->handle($this->admin, $product, ($this->input)(['opening_quantity' => 50]))))
        ->toHaveKey('opening_quantity');
});

test('cashiers cannot change the catalog', function () {
    expect(fn () => app(SaveProduct::class)->handle(cashier(), null, ($this->input)()))->toThrow(AuthorizationException::class);
});

test('product codes are unique', function () {
    app(SaveProduct::class)->handle($this->admin, null, ($this->input)());

    expect(validationErrors(fn () => app(SaveProduct::class)->handle($this->admin, null, ($this->input)(['name' => 'Other']))))->toHaveKey('sku');
});

/**
 * A real upload, not Laravel's fake: a fake reports its type from the file
 * name, so a script called photo.jpg would look like a JPEG. A real upload
 * is checked by its content, as it is in production.
 */
function realUpload(string $name, string $contents): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'upload');
    file_put_contents($path, $contents);

    return new UploadedFile($path, $name, null, null, test: true);
}

const ONE_PIXEL_PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

// 2018 bug A5: the photo kept its own file name inside public/, so an uploaded x.php could run.
test('a photo must be a real image', function (Closure $file) {
    expect(validationErrors(fn () => app(SaveProduct::class)->handle($this->admin, null, ($this->input)(), $file())))->toHaveKey('image');

    expect(Storage::disk('public')->allFiles())->toBeEmpty();
})->with([
    'a PHP script' => [fn () => realUpload('shell.php', '<?php echo "hi";')],
    'a script renamed to .jpg' => [fn () => realUpload('photo.jpg', '<?php echo "hi";')],
    'a real image named .php' => [fn () => realUpload('evil.php', base64_decode(ONE_PIXEL_PNG))],
    'a PDF' => [fn () => realUpload('price-list.pdf', "%PDF-1.4\n%âãÏÓ\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF")],
]);

test('a real image passes and is saved with an image extension, whatever its name', function () {
    $product = app(SaveProduct::class)->handle($this->admin, null, ($this->input)(), realUpload('photo.png.jpg', base64_decode(ONE_PIXEL_PNG)));

    expect($product->image_path)->toMatch('#^products/[A-Za-z0-9]{40}\.png$#');
    Storage::disk('public')->assertExists($product->image_path);
});

test('a photo is stored under a random name, and the old one is removed when replaced', function () {
    $product = app(SaveProduct::class)->handle($this->admin, null, ($this->input)(), UploadedFile::fake()->image('../../evil name.png'));
    $first = $product->image_path;

    expect($first)->toStartWith('products/')
        ->and($first)->not->toContain('evil');
    Storage::disk('public')->assertExists($first);

    $product = app(SaveProduct::class)->handle($this->admin, $product, ($this->input)(), UploadedFile::fake()->image('new.jpg'));

    Storage::disk('public')->assertMissing($first);
    Storage::disk('public')->assertExists($product->image_path);
});
