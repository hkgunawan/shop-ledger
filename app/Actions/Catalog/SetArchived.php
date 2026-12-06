<?php

namespace App\Actions\Catalog;

use App\Enums\Ability;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * Products, customers and suppliers are archived, never deleted: old sales
 * and purchases keep pointing at them, but they no longer show up in the
 * sale and purchase screens.
 */
final class SetArchived
{
    public function handle(User $by, Product|Customer|Supplier $record, bool $archived): void
    {
        Gate::forUser($by)->authorize(Ability::ManageCatalog->value);

        $record->archived_at = $archived ? now() : null;
        $record->save();
    }
}
