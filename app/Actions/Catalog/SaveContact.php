<?php

namespace App\Actions\Catalog;

use App\Enums\Ability;
use App\Models\Customer;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

/**
 * Creates or updates a customer or a supplier (pass a new, empty model to create one).
 */
final class SaveContact
{
    /**
     * @template T of Customer|Supplier
     *
     * @param  T  $contact
     * @param  array<string, mixed>  $input  name, phone, address, notes; for a customer also is_trader
     * @return T
     */
    public function handle(User $by, Customer|Supplier $contact, array $input): Customer|Supplier
    {
        Gate::forUser($by)->authorize(Ability::ManageCatalog->value);

        /** @var array{name: string, phone: string|null, address: string|null, notes: string|null, is_trader?: bool} $data */
        $data = Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'is_trader' => ['sometimes', 'boolean'],
        ])->validate();

        $contact->fill([
            'name' => trim($data['name']),
            'phone' => self::blankToNull($data['phone'] ?? null),
            'address' => self::blankToNull($data['address'] ?? null),
            'notes' => self::blankToNull($data['notes'] ?? null),
        ]);

        if ($contact instanceof Customer && array_key_exists('is_trader', $data)) {
            $contact->is_trader = (bool) $data['is_trader'];
        }

        $contact->save();

        return $contact;
    }

    private static function blankToNull(?string $value): ?string
    {
        return $value === null || trim($value) === '' ? null : trim($value);
    }
}
