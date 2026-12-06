<?php

namespace App\Actions\Catalog;

use App\Enums\Ability;
use App\Models\Category;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * A category can only be removed while no product uses it.
 */
final class DeleteCategory
{
    public function handle(User $by, Category $category): void
    {
        Gate::forUser($by)->authorize(Ability::ManageCatalog->value);

        if ($category->products()->exists()) {
            throw ValidationException::withMessages([
                'category' => __('This category still has products. Move them to another category first.'),
            ]);
        }

        $category->delete();
    }
}
