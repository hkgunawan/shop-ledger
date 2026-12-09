<?php

namespace App\Livewire;

use App\Reports\DateRange;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * A page that shows one period, kept in the address bar as ?from=…&to=….
 *
 * The date fields always show the period in use: the current month when
 * nothing is given, and a corrected range when the address holds something
 * that is not a real date, or a range typed backwards. The address bar
 * stays clean until someone picks a different period.
 */
abstract class PeriodPage extends Component
{
    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    /**
     * Runs after mount() on the first request and after the page's state
     * is restored on every later one. A page that needs its own booted()
     * must call parent::booted().
     */
    public function booted(): void
    {
        $this->showDatesInUse();
    }

    public function updatedFrom(): void
    {
        $this->showDatesInUse();
    }

    public function updatedTo(): void
    {
        $this->showDatesInUse();
    }

    #[Computed]
    public function range(): DateRange
    {
        return $this->todayOnly() ? DateRange::today() : DateRange::fromInput($this->from, $this->to);
    }

    /**
     * A page can keep some users to today, whatever the address bar says.
     */
    protected function todayOnly(): bool
    {
        return false;
    }

    private function showDatesInUse(): void
    {
        $range = $this->todayOnly() ? DateRange::today() : DateRange::fromInput($this->from, $this->to);

        $this->from = $range->from->toDateString();
        $this->to = $range->to->toDateString();

        unset($this->range);
    }
}
