<?php

namespace App\Stats;

use Illuminate\Support\Carbon;

/** A range of whole days, both ends included, in the time zone of the app (ATB-14.2). */
final class Period
{
    public function __construct(public readonly Carbon $from, public readonly Carbon $to) {}

    /** Number of days the period covers. */
    public function days(): int
    {
        return (int) $this->from->diffInDays($this->to) + 1;
    }

    /** The period of the same length that ends the day before this one starts. */
    public function previous(): self
    {
        $days = $this->days();

        return new self($this->from->copy()->subDays($days), $this->from->copy()->subDay());
    }

    /**
     * @return array{from: string, to: string, days: int}
     */
    public function toArray(): array
    {
        return ['from' => $this->from->toDateString(), 'to' => $this->to->toDateString(), 'days' => $this->days()];
    }
}
