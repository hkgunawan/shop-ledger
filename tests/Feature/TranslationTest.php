<?php

use App\Models\Customer;
use App\Models\Product;
use App\Models\User;

/**
 * Every string the app shows through __(), trans_choice() or a page #[Title].
 *
 * @return list<string>
 */
function shownStrings(): array
{
    $patterns = [
        "/(?:__|trans_choice)\\(\\s*'((?:[^'\\\\]|\\\\.)*)'/",
        "/#\\[Title\\('((?:[^'\\\\]|\\\\.)*)'\\)\\]/",
    ];
    $strings = [];

    foreach (['app', 'resources/views'] as $folder) {
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path($folder), FilesystemIterator::SKIP_DOTS));

        foreach ($files as $file) {
            if (! str_ends_with($file->getFilename(), '.php')) {
                continue;
            }

            foreach ($patterns as $pattern) {
                preg_match_all($pattern, (string) file_get_contents($file->getPathname()), $matches);

                foreach ($matches[1] as $string) {
                    $strings[] = str_replace("\\'", "'", $string);
                }
            }
        }
    }

    return array_values(array_unique($strings));
}

test('every string on screen has an Indonesian translation', function () {
    $indonesian = json_decode((string) file_get_contents(lang_path('id.json')), true, flags: JSON_THROW_ON_ERROR);
    $strings = shownStrings();

    expect(count($strings))->toBeGreaterThan(350)
        ->and(array_values(array_diff($strings, array_keys($indonesian))))->toBe([]);
});

test('an Indonesian user gets the shop in Indonesian, with rupiah written the local way', function () {
    $owner = User::factory()->owner()->create(['locale' => 'id']);
    $product = Product::factory()->prices(1_250_000, 1_200_000, 1_300_000)->withStock(5, 1_000_000, $owner)->create();
    sell($owner, [['product_id' => $product->id, 'quantity' => 1]]);

    $this->actingAs($owner)
        ->get(route('dashboard'))
        ->assertSee('Penjualan hari ini')
        ->assertSee('Rp 1.250.000');

    $this->get(route('reports.profit'))->assertSee('Laba kotor');
});

test('validation messages are in Indonesian too, with friendly field names', function () {
    // Actions take the language the request set; here there is no request, so set it.
    app()->setLocale('id');
    $owner = owner();

    $errors = validationErrors(fn () => sellOnCredit($owner, Customer::factory()->create(), [['product_id' => 999_999, 'quantity' => 0]]));

    expect($errors['items.0.product_id'][0])->toBe('Barang yang dipilih tidak ditemukan.')
        ->and($errors['items.0.quantity'][0])->toBe('Qty minimal 1.');
});
