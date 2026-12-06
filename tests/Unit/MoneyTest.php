<?php

use App\Support\Money;

test('amounts are read the way people type them', function (mixed $typed, mixed $read) {
    expect(Money::parse($typed))->toBe($read);
})->with([
    'plain' => ['15000', 15_000],
    'Indonesian thousands' => ['15.000', 15_000],
    'English thousands' => ['15,000', 15_000],
    'with Rp' => ['Rp 1.250.000', 1_250_000],
    'Rp without a space' => ['rp15.000', 15_000],
    'Rp. with a dot' => ['Rp. 15.000', 15_000],
    'price tag ",-"' => ['Rp 15.000,-', 15_000],
    'zero cents' => ['15.000,00', 15_000],
    'zero cents, English' => ['15,000.00', 15_000],
    'spaces' => [' 15 000 ', 15_000],
    'zero' => ['0', 0],
    'empty' => ['', null],
    'already a number' => [15_000, 15_000],
]);

// A cost copied from an invoice as "15.000,50" must not become 1,500,050.
test('anything that is not a whole amount is left for validation to reject', function (string $typed) {
    expect(Money::parse($typed))->toBe($typed);
})->with([
    'real cents' => ['15.000,50'],
    'a decimal' => ['10.5'],
    'letters' => ['lima ribu'],
    'negative' => ['-5.000'],
]);

test('amounts are written with the local thousands separator', function () {
    app()->setLocale('id');
    expect(Money::format(1_250_000))->toBe('Rp 1.250.000')
        ->and(Money::format(-5_000))->toBe('-Rp 5.000');

    app()->setLocale('en');
    expect(Money::format(1_250_000))->toBe('Rp 1,250,000')
        ->and(Money::format(null))->toBe('Rp 0');
});
