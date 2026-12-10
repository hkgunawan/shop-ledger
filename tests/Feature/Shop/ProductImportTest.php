<?php

use App\Actions\Catalog\ImportProducts;
use App\Models\Category;
use App\Models\Product;
use App\Reports\ExpiryReport;
use App\Support\ProductSheet;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\App;
use Livewire\Livewire;

beforeEach(function () {
    $this->owner = owner();
});

function importSheet(string $csv, bool $save = true): array
{
    return app(ImportProducts::class)->handle(test()->owner, ProductSheet::read($csv), $save);
}

test('a spreadsheet saved by Excel in Indonesian is read as it is meant', function () {
    // Excel's "sep=" line, semicolons, the old Windows encoding (é), "Rp" prices and a day-first date.
    $csv = "sep=;\r\nKode;Nama Barang;Kategori;Satuan;Harga Eceran;Harga Pedagang (Rp);Stok Awal;Modal;Tgl Kedaluwarsa;Warna\r\n"
        .mb_convert_encoding("JG01;Benih Jagung Café;Benih;bungkus;Rp 95.000;90.000;24;80.000;31/12/2027;kuning\r\n", 'Windows-1252', 'UTF-8');

    $sheet = ProductSheet::read($csv);

    expect($sheet['columns'])->toBe(['code', 'name', 'category', 'unit', 'retail_price', 'trader_price', 'stock', 'cost'])
        ->and($sheet['unknown'])->toBe(['Tgl Kedaluwarsa', 'Warna'])
        ->and($sheet['lines'])->toBe([3])
        ->and($sheet['rows'][0]['name'])->toBe('Benih Jagung Café')
        ->and(ProductSheet::number($sheet['rows'][0]['retail_price']))->toBe(95_000)
        ->and(ProductSheet::date('31/12/2027')->toDateString())->toBe('2027-12-31')
        ->and(ProductSheet::date('31.12.27')->toDateString())->toBe('2027-12-31')
        ->and(ProductSheet::date('2027-02-30'))->toBeFalse()
        ->and(ProductSheet::number('12,5'))->toBeFalse();
});

test('new products come in with their category, prices, opening stock and expiry date', function () {
    $result = importSheet("Name,Category,Unit,Price,Stock,Cost,Expiry date\nBenih Semangka 20 g,Benih,sachet,60000,12,45000,".ymd(200)."\nGramoxone 1 liter,Obat Tanaman,botol,95000,,,\n");

    expect($result)->saved->toBeTrue()->added->toBe(2)->problems->toBe(0);

    $seed = Product::query()->where('name', 'Benih Semangka 20 g')->sole();

    expect($seed->category->name)->toBe('Benih')
        ->and([$seed->retail_price, $seed->trader_price, $seed->credit_price])->toBe([60_000, 60_000, 60_000])
        ->and($seed->stock)->toBe(12)
        ->and(app(ExpiryReport::class)->onShelf()->first()['expires_on']->toDateString())->toBe(ymd(200))
        ->and(Product::query()->where('name', 'Gramoxone 1 liter')->sole()->stock)->toBe(0)
        ->and(Category::count())->toBe(2);
});

test('a product already in the shop gets new prices, but never new stock', function () {
    $category = Category::factory()->create(['name' => 'Benih']);
    $byCode = Product::factory()->withStock(10, 80_000, $this->owner)->create(['name' => 'Benih Jagung 1 kg', 'sku' => 'JG1', 'category_id' => $category->id, 'retail_price' => 90_000]);
    $byName = Product::factory()->create(['name' => 'Sabit', 'retail_price' => 40_000, 'trader_price' => 38_000, 'unit' => 'buah']);

    $result = importSheet("Code;Name;Retail price;Stock\nJG1;;95.000;50\n;sabit;45.000;\n");

    expect($result)->saved->toBeTrue()->updated->toBe(2)->added->toBe(0)
        ->and($result['rows'][0]['notes'])->toHaveCount(1);

    expect($byCode->refresh())->retail_price->toBe(95_000)->stock->toBe(10)->name->toBe('Benih Jagung 1 kg')
        ->and($byName->refresh())->retail_price->toBe(45_000)->trader_price->toBe(38_000)->unit->toBe('buah');
});

test('one bad row stops the whole import, and each problem names its row', function () {
    Product::factory()->create(['name' => 'Cangkul', 'sku' => 'C1']);

    $result = importSheet("Code,Name,Price\nA1,Pupuk Urea 50 kg,365000\nA2,Pupuk ZA,dua ratus\nA1,Pupuk NPK,395000\nC2,Cangkul,120000\nA5,,1000\n");

    expect($result['saved'])->toBeFalse()
        ->and($result['problems'])->toBe(4)
        ->and(array_column($result['rows'], 'line'))->toBe([2, 3, 4, 5, 6])
        ->and($result['rows'][0]['errors'])->toBe([])
        ->and($result['rows'][1]['errors'][0])->toContain('dua ratus')
        ->and($result['rows'][2]['errors'])->toContain('This code is in the file twice.')
        ->and($result['rows'][3]['errors'])->toContain('A product with this name already has the code C1.')
        ->and($result['rows'][4]['errors'])->not->toBe([])
        ->and(Product::count())->toBe(1);
});

test('a file without column names is refused', function () {
    expect(validationErrors(fn () => importSheet("Pupuk Urea,365000\n")))->toHaveKey('file');
});

test('the downloaded list comes back in unchanged, in both languages', function (string $locale) {
    $this->owner->update(['locale' => $locale]);
    $product = Product::factory()->withStock(7, 52_000, $this->owner)->create(['name' => 'Fungisida; serbuk "250 g"', 'sku' => 'F250', 'retail_price' => 65_000]);

    $csv = (string) $this->actingAs($this->owner)->get(route('products.export'))->assertOk()->getContent();

    expect($csv)->toStartWith("sep=;\n")
        ->toContain($locale === 'id' ? 'Harga eceran' : 'Retail price');

    App::setLocale($locale);

    $edited = str_replace(';65000;', ';67500;', $csv);
    $result = importSheet($edited);

    expect($result)->saved->toBeTrue()->updated->toBe(1)
        ->and($product->refresh())->retail_price->toBe(67_500)->stock->toBe(7)->name->toBe('Fungisida; serbuk "250 g"');
})->with(['en', 'id']);

test('the import page previews the file, then saves it', function () {
    $this->actingAs(admin());
    $file = UploadedFile::fake()->createWithContent('barang.csv', "Nama;Harga\nPupuk Urea 50 kg;365.000\n");

    Livewire::test('pages::products.import')
        ->set('file', $file)
        ->assertSee('Pupuk Urea 50 kg')
        ->assertSet('preview.added', 1)
        ->call('import')
        ->assertRedirect(route('products.index'));

    expect(Product::query()->sole()->retail_price)->toBe(365_000);
});
