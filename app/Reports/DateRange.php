<?php

namespace App\Reports;

use Carbon\CarbonImmutable;

/**
 * The period a report covers. Reports open on the current month (the 2018
 * version opened on Nov 2017 – Feb 2018, so every report looked empty), and
 * dates from the address bar are checked before they get near a query.
 */
final readonly class DateRange
{
    public function __construct(
        public CarbonImmutable $from,
        public CarbonImmutable $to,
    ) {}

    public static function thisMonth(): self
    {
        $today = CarbonImmutable::today();

        return new self($today->startOfMonth(), $today);
    }

    public static function today(): self
    {
        $today = CarbonImmutable::today();

        return new self($today, $today);
    }

    /**
     * Anything missing or not a real "Y-m-d" date falls back to this month;
     * a range given backwards is turned around.
     */
    public static function fromInput(mixed $from, mixed $to): self
    {
        $default = self::thisMonth();
        $start = self::parse($from) ?? $default->from;
        $end = self::parse($to) ?? $default->to;

        return $start->greaterThan($end) ? new self($end, $start) : new self($start, $end);
    }

    /**
     * @return array{0: string, 1: string}
     */
    public function bounds(): array
    {
        return [$this->from->toDateString(), $this->to->toDateString()];
    }

    private static function parse(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }

        $date = CarbonImmutable::createFromFormat('!Y-m-d', $value);

        // createFromFormat rolls 2026-02-31 over to March; refuse it instead.
        return $date !== null && $date->toDateString() === $value ? $date : null;
    }
}
