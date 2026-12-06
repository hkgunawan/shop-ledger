<?php

use App\Reports\DateRange;
use Carbon\CarbonImmutable;

beforeEach(fn () => CarbonImmutable::setTestNow('2026-12-06 10:00:00'));
afterEach(fn () => CarbonImmutable::setTestNow());

test('a report opens on the current month up to today', function () {
    expect(DateRange::fromInput(null, null)->bounds())->toBe(['2026-12-01', '2026-12-06']);
});

test('a range typed backwards is turned around', function () {
    expect(DateRange::fromInput('2026-11-30', '2026-11-01')->bounds())->toBe(['2026-11-01', '2026-11-30']);
});

test('dates that are not real fall back to the current month', function (mixed $from, array $bounds) {
    expect(DateRange::fromInput($from, '2026-12-06')->bounds())->toBe($bounds);
})->with([
    'February 31st' => ['2026-02-31', ['2026-12-01', '2026-12-06']],
    'not a date' => ['yesterday', ['2026-12-01', '2026-12-06']],
    'day first' => ['06-12-2026', ['2026-12-01', '2026-12-06']],
    'an array from the URL' => [['2026-01-01'], ['2026-12-01', '2026-12-06']],
    'a real date' => ['2026-02-28', ['2026-02-28', '2026-12-06']],
]);
