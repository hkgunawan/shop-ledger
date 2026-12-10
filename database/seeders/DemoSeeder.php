<?php

namespace Database\Seeders;

use App\Actions\Cash\RecordCashEntry;
use App\Actions\Catalog\SaveCategory;
use App\Actions\Catalog\SaveContact;
use App\Actions\Catalog\SaveProduct;
use App\Actions\Purchases\RecordPurchase;
use App\Actions\Purchases\RecordPurchaseReturn;
use App\Actions\Purchases\RecordSupplierPayment;
use App\Actions\Sales\RecordCustomerPayment;
use App\Actions\Sales\RecordSale;
use App\Actions\Sales\RecordSaleReturn;
use App\Actions\Sales\VoidSale;
use App\Actions\Sales\WriteOffSale;
use App\Actions\Stock\CountStock;
use App\Enums\CashEntryKind;
use App\Enums\Role;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\Setting;
use App\Models\Supplier;
use App\Models\User;
use App\Reports\CashBook;
use App\Support\Demo;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Random\Engine\Mt19937;
use Random\Randomizer;
use RuntimeException;

/**
 * Two months of a made-up farm-supply shop ("Toko Tani Contoh"), entered
 * through the same actions the screens use, so stock, average costs, debts
 * and the cash book all add up. The numbers are random but repeatable.
 *
 * Logins (password "password"): pemilik (owner), admin, kasir (cashier).
 */
class DemoSeeder extends Seeder
{
    private const DAYS = 60;

    private User $owner;

    private User $cashier;

    /** The real today: the clock is moved through the past while the days are entered. */
    private CarbonImmutable $today;

    private Randomizer $random;

    /** @var array<int, int> product id => stock level to restock to */
    private array $restockTo = [];

    /** @var array<int, int> product id => the supplier's usual price */
    private array $usualCost = [];

    /** @var array<int, int|null> product id => days from delivery to the expiry date printed on it */
    private array $shelfDays = [];

    public function run(): void
    {
        if (User::query()->exists()) {
            throw new RuntimeException('The demo data needs an empty database. Use: php artisan migrate:fresh --seeder=DemoSeeder');
        }

        // Its own seeded generator: the demo is the same on every run, whatever
        // else in the process uses PHP's shared one (mt_rand, shuffle, array_rand).
        $this->random = new Randomizer(new Mt19937(2018));

        $this->shop();
        $this->staff();
        [$products, $suppliers] = $this->catalog();
        $customers = $this->customers();
        $this->today = CarbonImmutable::today();
        $start = $this->today->subDays(self::DAYS);

        // Each day is entered on that day, as the shop would enter it: the
        // clock is set to the day, so a cashier's sales pass the limit on how
        // far back a cashier may date them. Whatever clock was set before
        // (a test's) comes back afterwards.
        $clock = Carbon::getTestNow();

        try {
            Carbon::setTestNow($start);
            app(RecordCashEntry::class)->handle($this->owner, ['occurred_on' => $start->toDateString(), 'kind' => CashEntryKind::OwnerIn->value, 'amount' => 20_000_000, 'description' => 'Modal awal']);
            $this->openingPurchases($products, $suppliers, $start);

            for ($day = $start->addDay(); $day->lessThanOrEqualTo($this->today); $day = $day->addDay()) {
                Carbon::setTestNow($day);
                $this->sellFor($day, $products, $customers);
                $this->collectPayments($day);
                $this->payExpenses($day);

                if ($day->isMonday()) {
                    $this->restock($day, $products, $suppliers);
                }

                $this->paySuppliers($day);
            }
        } finally {
            Carbon::setTestNow($clock);
        }

        $this->specialCases();
    }

    private function shop(): void
    {
        Setting::put('shop_name', 'Toko Tani Contoh');
        Setting::put('shop_address', 'Jl. Contoh No. 1, Kabupaten Contoh');
        Setting::put('shop_phone', '0812-0000-0000');
        Setting::put('receipt_footer', 'Terima kasih atas kunjungan Anda');

        // Demo mode only takes effect on a database that carries this mark.
        Setting::put(Demo::DATA_SETTING, '1');
    }

    private function staff(): void
    {
        $make = function (string $username, string $name, Role $role): User {
            $user = new User;
            $user->username = $username;
            $user->name = $name;
            $user->password = 'password';
            $user->role = $role;
            $user->is_active = true;
            $user->save();

            return $user;
        };

        $this->owner = $make('pemilik', 'Pemilik Demo', Role::Owner);
        $make('admin', 'Admin Demo', Role::Admin);
        $this->cashier = $make('kasir', 'Kasir Demo', Role::Cashier);
    }

    /**
     * @return array{0: non-empty-list<Product>, 1: non-empty-list<Supplier>}
     */
    private function catalog(): array
    {
        $catalog = [
            'Pupuk' => [
                ['Pupuk Urea 50 kg', 'sak', 365_000, 355_000, 380_000, 330_000, 5, 20, null],
                ['Pupuk NPK 15-15-15 50 kg', 'sak', 395_000, 385_000, 410_000, 360_000, 5, 15, null],
                ['Pupuk ZA 50 kg', 'sak', 245_000, 238_000, 255_000, 220_000, 4, 12, null],
                ['Pupuk Kandang Organik 25 kg', 'sak', 35_000, 32_000, 38_000, 25_000, 10, 40, null],
            ],
            'Benih' => [
                ['Benih Padi Ciherang 5 kg', 'bungkus', 75_000, 72_000, 80_000, 62_000, 10, 30, 120],
                ['Benih Jagung Hibrida 1 kg', 'bungkus', 95_000, 90_000, 100_000, 80_000, 10, 25, 180],
                ['Benih Cabai Rawit 10 g', 'sachet', 25_000, 23_000, 27_000, 18_000, 15, 40, 45],
                ['Benih Semangka 20 g', 'sachet', 60_000, 56_000, 64_000, 45_000, 8, 24, 240],
            ],
            'Obat Tanaman' => [
                ['Insektisida Cair 500 ml', 'botol', 85_000, 81_000, 90_000, 70_000, 6, 18, 365],
                ['Fungisida Serbuk 250 g', 'bungkus', 65_000, 62_000, 69_000, 52_000, 6, 16, 70],
                ['Herbisida 1 liter', 'botol', 110_000, 105_000, 116_000, 92_000, 5, 12, 720],
            ],
            'Alat Pertanian' => [
                ['Cangkul Baja', 'buah', 120_000, 112_000, 128_000, 95_000, 3, 8, null],
                ['Sprayer Elektrik 16 liter', 'buah', 650_000, 620_000, 690_000, 540_000, 2, 4, null],
                ['Sabit', 'buah', 45_000, 42_000, 48_000, 33_000, 4, 10, null],
            ],
            'Pakan Ternak' => [
                ['Pakan Ayam Petelur 50 kg', 'sak', 420_000, 410_000, 435_000, 385_000, 4, 10, null],
                ['Dedak Halus 25 kg', 'sak', 95_000, 90_000, 100_000, 78_000, 8, 20, null],
            ],
        ];

        $products = [];
        $sku = 100;

        foreach ($catalog as $categoryName => $items) {
            $category = app(SaveCategory::class)->handle($this->owner, null, ['name' => $categoryName]);

            foreach ($items as [$name, $unit, $retail, $trader, $credit, $cost, $minStock, $restockTo, $shelfDays]) {
                $product = app(SaveProduct::class)->handle($this->owner, null, [
                    'category_id' => $category->id,
                    'name' => $name,
                    'sku' => 'TT'.$sku++,
                    'unit' => $unit,
                    'description' => null,
                    'retail_price' => $retail,
                    'trader_price' => $trader,
                    'credit_price' => $credit,
                    'min_stock' => $minStock,
                ]);

                $this->restockTo[$product->id] = $restockTo;
                $this->usualCost[$product->id] = $cost;
                $this->shelfDays[$product->id] = $shelfDays;
                $products[] = $product;
            }
        }

        $suppliers = [];

        foreach (['Distributor Pupuk Contoh', 'Pemasok Benih Contoh', 'Grosir Alat Tani Contoh'] as $index => $name) {
            $suppliers[] = app(SaveContact::class)->handle($this->owner, new Supplier, [
                'name' => $name,
                'phone' => '0341-00000'.$index,
                'address' => 'Kota Contoh',
                'notes' => null,
            ]);
        }

        return [$products, $suppliers];
    }

    /**
     * @return non-empty-list<Customer>
     */
    private function customers(): array
    {
        $customers = [];

        foreach (['Pak Darto', 'Bu Sri Wahyuni', 'Pak Slamet', 'Kelompok Tani Subur', 'Bu Lastri', 'Pak Joko Susilo', 'Kios Tani Makmur'] as $index => $name) {
            $customers[] = app(SaveContact::class)->handle($this->owner, new Customer, [
                'name' => $name,
                'phone' => '0813-0000-00'.str_pad((string) $index, 2, '0', STR_PAD_LEFT),
                'address' => 'Desa Contoh',
                'notes' => $name === 'Kios Tani Makmur' ? 'Kios di pasar desa, beli untuk dijual lagi.' : null,
                // A kiosk resells what it buys, so it pays the trader price for cash.
                'is_trader' => $name === 'Kios Tani Makmur',
            ]);
        }

        return $customers;
    }

    /**
     * @param  list<Product>  $products
     * @param  non-empty-list<Supplier>  $suppliers
     */
    private function openingPurchases(array $products, array $suppliers, CarbonImmutable $day): void
    {
        foreach (array_chunk($products, 5) as $index => $chunk) {
            // The first supplier gives 30 days to pay for the opening stock.
            app(RecordPurchase::class)->handle($this->owner, [
                'supplier_id' => $suppliers[$index % count($suppliers)]->id,
                'payment_type' => $index === 0 ? 'credit' : 'cash',
                'occurred_on' => $day->toDateString(),
                'due_on' => $index === 0 ? $day->addDays(30)->toDateString() : null,
                'supplier_invoice_no' => 'AWAL-'.($index + 1),
                'items' => array_map(fn (Product $product) => [
                    'product_id' => $product->id,
                    'quantity' => $this->restockTo[$product->id],
                    'unit_cost' => $this->usualCost[$product->id],
                    'expires_on' => $this->expiryFor($product, $day),
                ], $chunk),
            ]);
        }
    }

    /**
     * @param  list<Product>  $products
     * @param  non-empty-list<Customer>  $customers
     */
    private function sellFor(CarbonImmutable $day, array $products, array $customers): void
    {
        $count = $day->isSunday() ? $this->random->getInt(0, 2) : $this->random->getInt(1, 5);

        // Whoever opens the demo sees today's sales, whatever day it is.
        if ($day->equalTo($this->today)) {
            $count = max(3, $count);
        }

        for ($i = 0; $i < $count; $i++) {
            $inStock = Product::query()->where('stock', '>', 0)->pluck('stock', 'id')->all();
            $ids = array_keys($inStock);
            $ids = $this->random->shuffleArray($ids);
            $picked = array_slice($ids, 0, $this->random->getInt(1, 3));

            if ($picked === []) {
                return;
            }

            $items = array_map(fn (int $id) => ['product_id' => $id, 'quantity' => min($inStock[$id], $this->random->getInt(1, 3))], $picked);
            $customer = $this->chance(35) ? $this->pick($customers) : null;
            // The kiosk pays cash, at the trader price; farmers often pay after the harvest.
            $credit = $customer !== null && ! $customer->is_trader && $this->chance(55);

            app(RecordSale::class)->handle($this->chance(80) ? $this->cashier : $this->owner, [
                'customer_id' => $customer?->id,
                'payment_type' => $credit ? 'credit' : 'cash',
                'occurred_on' => $day->toDateString(),
                'due_on' => $credit ? $day->addDays($this->random->getInt(0, 1) === 0 ? 14 : 30)->toDateString() : null,
                'items' => $items,
            ]);
        }
    }

    private function collectPayments(CarbonImmutable $day): void
    {
        $open = Sale::query()->open()->where('occurred_on', '<=', $day->subDays(5)->toDateString())->get();

        foreach ($open as $sale) {
            if (! $this->chance(12)) {
                continue;
            }

            $balance = $sale->balance();
            $amount = $this->chance(60) ? $balance : (int) (round($balance / 2 / 1000) * 1000);

            if ($amount > 0) {
                app(RecordCustomerPayment::class)->handle($this->cashier, $sale, ['amount' => $amount, 'occurred_on' => $day->toDateString()]);
            }
        }
    }

    private function payExpenses(CarbonImmutable $day): void
    {
        $entries = [];

        if ($day->day === 1) {
            $entries[] = [CashEntryKind::OwnerOut, 2_000_000, 'Diambil pemilik untuk keperluan rumah'];
        }

        if ($day->day === 25) {
            $entries[] = [CashEntryKind::Expense, 1_800_000, 'Gaji karyawan'];
        }

        if ($day->day === 10) {
            $entries[] = [CashEntryKind::Expense, 385_000, 'Listrik dan air'];
        }

        if ($day->isSaturday()) {
            $entries[] = [CashEntryKind::Expense, 75_000, 'Bensin antar barang'];
        }

        if ($day->day === 20) {
            $entries[] = [CashEntryKind::Income, 60_000, 'Jual karung bekas'];
        }

        foreach ($entries as [$kind, $amount, $description]) {
            if ($kind === CashEntryKind::Expense || $kind === CashEntryKind::OwnerOut) {
                $this->ensureCash($day, $amount);
            }

            app(RecordCashEntry::class)->handle($this->owner, ['occurred_on' => $day->toDateString(), 'kind' => $kind->value, 'amount' => $amount, 'description' => $description]);
        }
    }

    /**
     * @param  list<Product>  $products
     * @param  non-empty-list<Supplier>  $suppliers
     */
    private function restock(CarbonImmutable $day, array $products, array $suppliers): void
    {
        $low = Product::query()->whereIn('id', array_map(fn (Product $product) => $product->id, $products))->get()
            ->filter(fn (Product $product) => $product->stock < $product->min_stock * 2);

        if ($low->isEmpty()) {
            return;
        }

        $credit = $this->chance(50);
        $supplier = $this->pick($suppliers);
        $items = $low->map(function (Product $product) use ($day) {
            $base = $this->usualCost[$product->id];

            return [
                'product_id' => $product->id,
                'quantity' => max(1, $this->restockTo[$product->id] - $product->stock),
                // Suppliers raise prices a little over time, so the average cost moves.
                'unit_cost' => (int) (round($base * (1 + $this->random->getInt(0, 6) / 100) / 100) * 100),
                'expires_on' => $this->expiryFor($product, $day),
            ];
        })->values()->all();

        if (! $credit) {
            $this->ensureCash($day, array_sum(array_map(fn (array $item) => $item['quantity'] * $item['unit_cost'], $items)));
        }

        app(RecordPurchase::class)->handle($this->owner, [
            'supplier_id' => $supplier->id,
            'payment_type' => $credit ? 'credit' : 'cash',
            'occurred_on' => $day->toDateString(),
            'due_on' => $credit ? $day->addDays(21)->toDateString() : null,
            'supplier_invoice_no' => 'INV-'.$day->format('ymd'),
            'items' => $items,
        ]);
    }

    /**
     * The date printed on a delivery of seed or farm chemicals; the short
     * shelf lives make the demo show stock that expires soon, and some
     * that already has.
     */
    private function expiryFor(Product $product, CarbonImmutable $day): ?string
    {
        $days = $this->shelfDays[$product->id] ?? null;

        return $days === null ? null : $day->addDays($days)->toDateString();
    }

    private function paySuppliers(CarbonImmutable $day): void
    {
        foreach (Purchase::query()->open()->where('due_on', '<=', $day->addDays(2)->toDateString())->get() as $purchase) {
            $balance = $purchase->balance();

            if ($balance > 0) {
                $this->ensureCash($day, $balance);
                app(RecordSupplierPayment::class)->handle($this->owner, $purchase, ['amount' => $balance, 'occurred_on' => $day->toDateString()]);
            }
        }
    }

    /**
     * A few of the things that make a shop's books interesting: a return,
     * a write-off, a voided sale, goods sent back, a stock count.
     */
    private function specialCases(): void
    {
        $today = CarbonImmutable::today()->toDateString();

        $creditSale = Sale::query()->open()->with('items')->orderBy('id')->first();
        if ($creditSale !== null) {
            app(RecordSaleReturn::class)->handle($this->cashier, $creditSale, [
                'occurred_on' => $today,
                'notes' => 'Kemasan rusak',
                'items' => [['sale_item_id' => $creditSale->items->first()->id, 'quantity' => 1]],
            ]);
        }

        $oldDebt = Sale::query()->open()->orderBy('occurred_on')->first();
        if ($oldDebt !== null && $oldDebt->balance() > 0) {
            app(WriteOffSale::class)->handle($this->owner, $oldDebt, ['reason' => 'Pelanggan pindah ke luar kota', 'occurred_on' => $today]);
        }

        $mistake = app(RecordSale::class)->handle($this->cashier, [
            'payment_type' => 'cash',
            'occurred_on' => $today,
            'items' => [['product_id' => Product::query()->where('stock', '>', 0)->value('id'), 'quantity' => 1]],
        ]);
        app(VoidSale::class)->handle($this->owner, $mistake, ['reason' => 'Salah input barang']);

        $purchase = Purchase::query()->notVoided()->with('items.product')->latest('id')->first();
        $item = $purchase?->items->first(fn ($item) => $item->product->stock > 0);
        if ($purchase !== null && $item !== null) {
            app(RecordPurchaseReturn::class)->handle($this->owner, $purchase, [
                'occurred_on' => $today,
                'notes' => 'Segel rusak',
                'items' => [['purchase_item_id' => $item->id, 'quantity' => 1]],
            ]);
        }

        $counted = Product::query()->where('stock', '>', 2)->orderBy('id')->first();
        if ($counted !== null) {
            app(CountStock::class)->handle($this->owner, $counted, ['counted_quantity' => $counted->stock - 1, 'notes' => 'Satu karung sobek']);
        }
    }

    /**
     * Before money leaves the till, the owner tops it up if it would not
     * cover the payment and still leave a float, as owners do. Keeps the
     * demo's cash book above zero whatever day it is seeded on.
     */
    private function ensureCash(CarbonImmutable $day, int $needed): void
    {
        $shortfall = $needed + 1_000_000 - app(CashBook::class)->balanceBefore($day->addDay());

        if ($shortfall > 0) {
            app(RecordCashEntry::class)->handle($this->owner, [
                'occurred_on' => $day->toDateString(),
                'kind' => CashEntryKind::OwnerIn->value,
                'amount' => (int) (ceil($shortfall / 1_000_000) * 1_000_000),
                'description' => 'Tambahan modal',
            ]);
        }
    }

    private function chance(int $percent): bool
    {
        return $this->random->getInt(1, 100) <= $percent;
    }

    /**
     * @template T
     *
     * @param  non-empty-list<T>  $items
     * @return T
     */
    private function pick(array $items): mixed
    {
        return $items[$this->random->pickArrayKeys($items, 1)[0]];
    }
}
