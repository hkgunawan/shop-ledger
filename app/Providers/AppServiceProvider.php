<?php

namespace App\Providers;

use App\Enums\Ability;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseReturn;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\User;
use App\Support\Demo;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureAbilities();
        $this->configureModels();
        $this->configureBlade();
        $this->configureProxies();
    }

    /**
     * A Blade "money" directive that prints whole rupiah the local way, escaped,
     * and @demo … @enddemo around what only the public demo shows.
     */
    protected function configureBlade(): void
    {
        Blade::directive('money', fn (string $expression): string => "<?php echo e(\App\Support\Money::format({$expression})); ?>");

        Blade::if('demo', fn (): bool => Demo::enabled());
    }

    /**
     * Behind a host's load balancer (TRUSTED_PROXIES), believe its
     * X-Forwarded-* headers, so links use https and rate limits see each
     * visitor's address.
     */
    public function configureProxies(): void
    {
        $proxies = config('app.trusted_proxies');

        if (! is_string($proxies) || trim($proxies) === '') {
            return;
        }

        $proxies = trim($proxies);

        TrustProxies::at($proxies === '*' ? '*' : array_map(trim(...), explode(',', $proxies)));
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): Password => app()->isProduction()
            ? Password::min(10)->letters()->numbers()
            : Password::min(8),
        );
    }

    /**
     * One Gate per ability. A switched-off user has no abilities at all.
     */
    protected function configureAbilities(): void
    {
        foreach (Ability::cases() as $ability) {
            Gate::define($ability->value, fn (User $user): bool => $user->hasAbility($ability));
        }
    }

    protected function configureModels(): void
    {
        // Outside production, fail loudly on lazy loading (N+1 queries),
        // silently dropped attributes and typos in attribute names.
        Model::shouldBeStrict(! app()->isProduction());

        Relation::enforceMorphMap([
            'user' => User::class,
            'product' => Product::class,
            'sale' => Sale::class,
            'sale_return' => SaleReturn::class,
            'purchase' => Purchase::class,
            'purchase_return' => PurchaseReturn::class,
        ]);
    }
}
