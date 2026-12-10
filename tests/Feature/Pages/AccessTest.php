<?php

use App\Enums\Role;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    $this->owner = owner();
    $this->product = Product::factory()->withStock(10, 1_000, $this->owner)->create();
    $this->sale = sellOnCredit(cashier(), Customer::factory()->create(), [['product_id' => $this->product->id, 'quantity' => 1]]);
    $this->purchase = buy($this->owner, Supplier::factory()->create(), [['product_id' => $this->product->id, 'quantity' => 1, 'unit_cost' => 1_000]]);
    $this->parameters = ['sale' => $this->sale->id, 'purchase' => $this->purchase->id, 'product' => $this->product->id];
});

/**
 * Fill a route's {placeholders} with real ids.
 */
function urlFor(string $uri, array $parameters): string
{
    return '/'.ltrim(preg_replace_callback('/\{(\w+)\??\}/', fn ($match) => (string) ($parameters[$match[1]] ?? 1), $uri), '/');
}

// 2018 bug A2: the dashboard, detail and print pages, and all income and expense
// pages worked without a login. This walks every page the app has, so a page
// added later without a login check fails here too.
test('every page sends guests to the login page', function () {
    $public = ['login', 'two-factor-challenge', 'up', '.well-known/passkey-endpoints', 'passkeys/login/options', 'storage/{path}'];
    $checked = 0;

    foreach (Route::getRoutes() as $route) {
        $uri = $route->uri();

        if (! in_array('GET', $route->methods(), true)
            || in_array($uri, $public, true)
            || str_starts_with($uri, 'flux/')
            || str_starts_with($uri, 'livewire')) {
            continue;
        }

        $response = $this->get(urlFor($uri, $this->parameters));

        if ($uri === '/') {
            $response->assertRedirect('/dashboard');

            continue;
        }

        expect($response->status())->toBe(302, "{$uri} should need a login")
            ->and($response->headers->get('Location'))->toBe(route('login'), "{$uri} should send guests to the login page");

        $checked++;
    }

    expect($checked)->toBeGreaterThan(25);
});

test('each role reaches exactly the pages it should', function (Role $role, array $allowed) {
    $user = User::factory()->create(['role' => $role]);
    $this->actingAs($user);

    $pages = [
        'dashboard', 'sales.index', 'sales.create', 'sales.show', 'sales.receipt',
        'purchases.index', 'purchases.create', 'purchases.show',
        'products.index', 'products.create', 'products.edit', 'products.expiry', 'products.import', 'products.export', 'categories.index', 'customers.index', 'suppliers.index',
        'users.index', 'cash.index', 'shop-settings',
        'reports.profit', 'reports.receivables', 'reports.payables', 'reports.sales', 'reports.stock', 'reports.stock-card',
    ];

    foreach ($pages as $name) {
        $route = Route::getRoutes()->getByName($name);
        $expected = in_array($name, $allowed, true) || $role === Role::Owner ? 200 : 403;

        expect($this->get(urlFor($route->uri(), $this->parameters))->status())->toBe($expected, "{$role->value} on {$name}");
    }
})->with([
    'owner' => [Role::Owner, []],
    'admin' => [Role::Admin, ['dashboard', 'products.index', 'products.create', 'products.edit', 'products.expiry', 'products.import', 'products.export', 'categories.index', 'customers.index', 'suppliers.index', 'users.index']],
    'cashier' => [Role::Cashier, ['dashboard', 'sales.index', 'sales.create', 'sales.show', 'sales.receipt', 'cash.index']],
]);

test('the sidebar only shows the links a role can use', function () {
    $this->actingAs(cashier());

    $this->get(route('dashboard'))
        ->assertSee(route('sales.create'))
        ->assertSee(route('cash.index'))
        ->assertDontSee(route('purchases.index'))
        ->assertDontSee(route('reports.profit'))
        ->assertDontSee(route('users.index'));
});
