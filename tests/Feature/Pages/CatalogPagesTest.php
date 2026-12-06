<?php

use App\Models\Category;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Supplier;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('public');
    $this->admin = admin();
    $this->actingAs($this->admin);
    $this->category = Category::factory()->create(['name' => 'Seeds']);
});

test('an admin adds a product with opening stock and a photo', function () {
    Livewire::test('pages::products.form')
        ->set('categoryId', (string) $this->category->id)
        ->set('name', 'Corn seed 1 kg')
        ->set('unit', 'pack')
        ->set('retailPrice', '85.000')
        ->set('traderPrice', '80.000')
        ->set('creditPrice', '90.000')
        ->set('openingQuantity', '24')
        ->set('openingUnitCost', '70.000')
        ->set('photo', UploadedFile::fake()->image('corn.png'))
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('products.index'));

    $product = Product::query()->sole();

    expect($product->stock)->toBe(24)
        ->and($product->retail_price)->toBe(85_000)
        ->and($product->image_path)->toEndWith('.png');
    Storage::disk('public')->assertExists($product->image_path);
});

test('editing a product keeps its stock and offers no stock field', function () {
    $product = Product::factory()->withStock(7, 1_000)->create(['category_id' => $this->category->id]);

    Livewire::test('pages::products.form', ['product' => $product])
        ->assertSet('name', $product->name)
        ->assertDontSee(__('Opening stock (optional)'))
        ->set('retailPrice', '12.500')
        ->call('save')
        ->assertHasNoErrors();

    expect($product->refresh()->retail_price)->toBe(12_500)
        ->and($product->stock)->toBe(7);
});

test('products can be archived and found again', function () {
    $product = Product::factory()->create(['name' => 'Old hoe']);

    Livewire::test('pages::products.index')
        ->assertSee('Old hoe')
        ->call('toggleArchived', $product->id)
        ->assertDontSee('Old hoe')
        ->set('archived', true)
        ->assertSee('Old hoe');

    expect($product->refresh()->archived_at)->not->toBeNull();
});

test('only the owner can count stock from the product list', function () {
    $product = Product::factory()->withStock(10, 1_000)->create();

    Livewire::test('pages::products.index')
        ->call('startCount', $product->id)
        ->set('countNotes', 'Trying')
        ->call('saveCount')
        ->assertForbidden();

    $this->actingAs(owner());

    Livewire::test('pages::products.index')
        ->call('startCount', $product->id)
        ->assertSet('countedQuantity', '10')
        ->set('countedQuantity', '9')
        ->set('countNotes', 'One bag torn')
        ->call('saveCount')
        ->assertHasNoErrors();

    expect($product->refresh()->stock)->toBe(9);
});

test('categories can be added, renamed and removed only while empty', function () {
    Livewire::test('pages::catalog.categories')
        ->call('edit')
        ->set('name', 'Tools')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSee('Tools');

    $tools = Category::query()->where('name', 'Tools')->sole();
    Product::factory()->create(['category_id' => $this->category->id]);

    Livewire::test('pages::catalog.categories')
        ->call('delete', $this->category->id)
        ->assertHasErrors('category')
        ->call('delete', $tools->id)
        ->assertHasNoErrors();

    expect(Category::query()->pluck('name')->all())->toBe(['Seeds']);
});

test('customers and suppliers can be added and edited', function (string $page, string $model) {
    Livewire::test($page)
        ->call('edit')
        ->set('name', 'Pak Harjo')
        ->set('phone', '0812 3456 789')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSee('Pak Harjo');

    $record = $model::query()->sole();

    Livewire::test($page)
        ->call('edit', $record->id)
        ->assertSet('name', 'Pak Harjo')
        ->set('address', 'Jl. Raya Tani 5')
        ->call('save');

    expect($record->refresh()->address)->toBe('Jl. Raya Tani 5');
})->with([
    'customers' => ['pages::catalog.customers', Customer::class],
    'suppliers' => ['pages::catalog.suppliers', Supplier::class],
]);
