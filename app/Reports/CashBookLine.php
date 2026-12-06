<?php

namespace App\Reports;

use Carbon\CarbonImmutable;

final readonly class CashBookLine
{
    public function __construct(
        public CarbonImmutable $date,
        public CarbonImmutable $enteredAt,
        public string $description,
        public int $in,
        public int $out,
        public int $balance = 0,
        public ?string $url = null,
    ) {}

    public function withBalance(int $balance): self
    {
        return new self($this->date, $this->enteredAt, $this->description, $this->in, $this->out, $balance, $this->url);
    }
}
