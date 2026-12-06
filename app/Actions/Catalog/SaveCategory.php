<?php

namespace App\Actions\Catalog;

use App\Enums\Ability;
use App\Models\Category;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final class SaveCategory
{
    /**
     * @param  array<string, mixed>  $input  name
     */
    public function handle(User $by, ?Category $category, array $input): Category
    {
        Gate::forUser($by)->authorize(Ability::ManageCatalog->value);

        /** @var array{name: string} $data */
        $data = Validator::make($input, [
            'name' => ['required', 'string', 'max:100', Rule::unique('categories', 'name')->ignore($category?->id)],
        ])->validate();

        $category ??= new Category;
        $category->name = trim($data['name']);
        $category->save();

        return $category;
    }
}
