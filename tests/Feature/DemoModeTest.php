<?php

use App\Http\Middleware\SetLocale;
use App\Models\Category;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Providers\AppServiceProvider;
use App\Support\Demo;
use Illuminate\Database\QueryException;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/*
| The public demo (DEMO_MODE=true): one-click logins, a banner, a language per
| visitor, and no changes that would lock out or confuse the next visitor, who
| shares the same logins.
*/

test('outside the demo there are no demo buttons, and the demo routes answer 404', function () {
    owner(['username' => 'pemilik']);

    $this->get(route('login'))->assertOk()->assertDontSee('data-test="demo-logins"', false);
    $this->post(route('demo.login', 'owner'))->assertNotFound();
    $this->post(route('demo.locale', 'id'))->assertNotFound();

    $this->assertGuest();
});

test('DEMO_MODE switched on by mistake in a real shop does nothing', function () {
    // A real shop's database: its own staff, and no mark from DemoSeeder.
    config(['demo.enabled' => true]);
    $owner = owner(['username' => 'pemilik']);

    $this->get(route('login'))->assertOk()->assertDontSee('data-test="demo-logins"', false);
    $this->post(route('demo.login', 'owner'))->assertNotFound();
    $this->assertGuest();

    $this->actingAs($owner)->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee('data-test="demo-banner"', false)
        ->assertHeaderMissing('X-Robots-Tag');

    $this->artisan('demo:snapshot')->assertFailed();
    $this->artisan('demo:reset')->assertFailed();
    $this->artisan('demo:refresh')->assertFailed();
});

describe('in the demo', function () {
    beforeEach(function () {
        config(['demo.enabled' => true]);
        Setting::put(Demo::DATA_SETTING, '1');
    });

    test('one click on the login page signs in as that role', function (string $role, string $username) {
        $user = User::factory()->{$role}()->create(['username' => $username]);

        $this->get(route('login'))->assertOk()->assertSee('data-test="demo-login-'.$role.'"', false);

        $this->post(route('demo.login', $role))->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
    })->with([
        'owner' => ['owner', 'pemilik'],
        'admin' => ['admin', 'admin'],
        'cashier' => ['cashier', 'kasir'],
    ]);

    test('every page shows the demo banner and asks search engines to stay away', function () {
        $this->actingAs(owner())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('data-test="demo-banner"', false)
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    });

    test('a reset that fails is logged, and the visitor still gets the page', function () {
        $snapshot = (string) tempnam(sys_get_temp_dir(), 'shop-ledger-not-a-snapshot-');
        file_put_contents($snapshot, 'not a database');
        config(['demo.snapshot' => $snapshot]);
        Exceptions::fake();

        try {
            // The first visit starts the clock; the one 31 minutes later tries the reset.
            $this->actingAs(owner())->get(route('dashboard'))->assertOk();
            $this->travel(31)->minutes();
            $this->get(route('dashboard'))->assertOk();

            Exceptions::assertReported(QueryException::class);
        } finally {
            @unlink($snapshot);
        }
    });

    test('without a saved copy to go back to, nothing is reset and no reset is promised', function () {
        config(['demo.snapshot' => storage_path('framework/testing/no-demo-snapshot.sqlite')]);

        $this->actingAs(owner())->get(route('dashboard'))->assertOk()->assertDontSee('Changes are wiped');
        $this->get(route('login'))->assertDontSee('Changes are wiped');
        $this->artisan('demo:reset')->expectsOutputToContain('demo:snapshot')->assertFailed();
    });

    test('each visitor picks their own language, and the shared login keeps its own', function () {
        $owner = owner(['username' => 'pemilik', 'locale' => 'en']);

        $this->from(route('login'))->post(route('demo.locale', 'id'))->assertRedirect(route('login'));
        $this->get(route('login'))->assertSee('Coba demo');

        $this->post(route('demo.login', 'owner'));
        $this->get(route('dashboard'))->assertSee('Penjualan hari ini');

        expect($owner->refresh()->locale)->toBe('en');
    });

    test('the profile saves only the language, and only for this visitor', function () {
        $owner = owner(['name' => 'Pemilik Demo', 'locale' => 'en']);
        $this->actingAs($owner);

        Livewire::test('pages::settings.profile')
            ->set('name', 'Someone Else')
            ->set('locale', 'id')
            ->call('updateProfileInformation')
            ->assertHasNoErrors();

        expect($owner->refresh()->name)->toBe('Pemilik Demo')
            ->and($owner->locale)->toBe('en')
            ->and(session(SetLocale::DEMO_SESSION_KEY))->toBe('id');
    });

    test('passwords stay as they are', function () {
        $owner = owner();
        $this->actingAs($owner);

        Livewire::test('pages::settings.security')
            ->set('current_password', 'password')
            ->set('password', 'a-new-password-1')
            ->set('password_confirmation', 'a-new-password-1')
            ->call('updatePassword')
            ->assertDispatched('toast-show');

        expect(Hash::check('password', $owner->refresh()->password))->toBeTrue();
    });

    test('two-factor and passkeys cannot be turned on, off or changed', function () {
        $owner = owner();
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()]);

        $this->post(route('two-factor.enable'))->assertForbidden();
        $this->post(route('two-factor.confirm'))->assertForbidden();
        $this->delete(route('two-factor.disable'))->assertForbidden();
        $this->post(route('two-factor.regenerate-recovery-codes'))->assertForbidden();
        $this->get(route('passkey.registration-options'))->assertForbidden();
        $this->post(route('passkey.store'))->assertForbidden();

        Livewire::test('pages::settings.two-factor-setup-modal', ['requiresConfirmation' => true])
            ->call('startTwoFactorSetup')
            ->assertDispatched('toast-show');

        expect($owner->refresh()->two_factor_secret)->toBeNull();
    });

    test('staff accounts stay as they are', function () {
        $this->actingAs(owner());

        Livewire::test('pages::users.index')
            ->call('edit')
            ->set('name', 'Someone New')
            ->set('username', 'baru')
            ->set('password', 'password123')
            ->set('password_confirmation', 'password123')
            ->call('save')
            ->assertDispatched('toast-show');

        expect(User::query()->where('username', 'baru')->exists())->toBeFalse();
    });

    test('the shop details stay as they are', function () {
        Setting::put('shop_name', 'Toko Tani Contoh');
        $this->actingAs(owner());

        Livewire::test('pages::shop-settings')
            ->set('shopName', 'Something else')
            ->call('save')
            ->assertDispatched('toast-show');

        expect(Setting::get('shop_name'))->toBe('Toko Tani Contoh');
    });

    test('a product saves, but an uploaded photo is never kept', function () {
        Storage::fake('public');
        $this->actingAs(admin());

        Livewire::test('pages::products.form')
            ->set('categoryId', (string) Category::factory()->create()->id)
            ->set('name', 'Corn seed 1 kg')
            ->set('unit', 'pack')
            ->set('retailPrice', '85.000')
            ->set('traderPrice', '80.000')
            ->set('creditPrice', '90.000')
            ->set('photo', UploadedFile::fake()->image('corn.png'))
            ->call('save')
            ->assertHasNoErrors();

        expect(Product::query()->where('name', 'Corn seed 1 kg')->sole()->image_path)->toBeNull()
            ->and(Storage::disk('public')->allFiles())->toBe([]);
    });

    test('the password page shows the demo password', function () {
        $this->actingAs(owner())
            ->get(route('password.confirm'))
            ->assertSee('Every demo login uses the password: password');
    });
});

describe('behind a load balancer', function () {
    afterEach(fn () => TrustProxies::flushState());

    test('with TRUSTED_PROXIES, links use the https address the visitor typed', function () {
        config(['app.trusted_proxies' => '*']);
        (new AppServiceProvider(app()))->configureProxies();

        $this->get(route('login'), ['X-Forwarded-Proto' => 'https', 'X-Forwarded-Host' => 'demo.example.com'])
            ->assertSee('action="https://demo.example.com/login"', false);
    });

    test('without it, forwarded headers are ignored', function () {
        $this->get(route('login'), ['X-Forwarded-Proto' => 'https', 'X-Forwarded-Host' => 'elsewhere.example.com'])
            ->assertDontSee('elsewhere.example.com');
    });
});
