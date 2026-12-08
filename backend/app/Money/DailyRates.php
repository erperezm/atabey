<?php

namespace App\Money;

use App\Models\DailyRate;
use App\Models\RateChange;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The USD rate of each day for the current project (ATB-2.7).
 *
 * The project admin or the platform admin sets it. Until today's rate exists, nothing in USD may
 * be saved or confirmed: document code calls {@see self::requireToday()} before it does. Each
 * document keeps the rate it used, so changing a past rate never changes a document.
 */
class DailyRates
{
    /** Today's date in the time zone of the business (America/Santo_Domingo). */
    public function today(): string
    {
        return Carbon::now(config('app.timezone'))->toDateString();
    }

    /** The rate of a day, or null when nobody has set it. */
    public function on(string $date): ?ExchangeRate
    {
        $row = DailyRate::query()->whereDate('rate_date', $date)->first();

        return $row === null ? null : new ExchangeRate($row->dop_per_usd);
    }

    /** Today's rate, or null while it is missing. */
    public function current(): ?ExchangeRate
    {
        return $this->on($this->today());
    }

    public function isMissingToday(): bool
    {
        return $this->current() === null;
    }

    /**
     * Today's rate, or a validation error that stops the save or confirmation of a USD document.
     */
    public function requireToday(): ExchangeRate
    {
        return $this->current() ?? throw ValidationException::withMessages([
            'exchange_rate' => [__('exchange_rates.missing')],
        ]);
    }

    /**
     * Sets or changes the rate of a day and records who did it. A day in the future is refused.
     */
    public function set(string $date, string $rate, ?User $by): DailyRate
    {
        if ($date > $this->today()) {
            throw ValidationException::withMessages(['date' => [__('exchange_rates.future')]]);
        }

        $value = (new ExchangeRate($rate))->value();

        return DB::transaction(function () use ($date, $value, $by): DailyRate {
            $row = DailyRate::query()->whereDate('rate_date', $date)->lockForUpdate()->first();
            $old = $row?->dop_per_usd;

            if ($row !== null && $old === $value) {
                return $row; // same value: nothing changed, nothing to record
            }

            $row ??= new DailyRate(['rate_date' => $date]);
            $row->fill(['dop_per_usd' => $value, 'set_by' => $by?->getKey()])->save();

            RateChange::query()->create([
                'rate_date' => $date,
                'old_rate' => $old,
                'new_rate' => $value,
                'changed_by' => $by?->getKey(),
            ]);

            return $row;
        });
    }

    /**
     * The most recent days with a rate, newest first.
     *
     * @return list<array{date: string, rate: string, set_by: string|null}>
     */
    public function recent(int $limit = 60): array
    {
        return DailyRate::query()->orderByDesc('rate_date')->limit($limit)->get()
            ->map(fn (DailyRate $row): array => [
                'date' => $row->rate_date->toDateString(),
                'rate' => $row->dop_per_usd,
                'set_by' => $row->set_by === null ? null : User::query()->whereKey($row->set_by)->value('name'),
            ])->all();
    }

    /**
     * The history of changes, newest first, with who made each one.
     *
     * @return list<array{date: string, old_rate: string|null, new_rate: string, changed_by: string|null, changed_at: string}>
     */
    public function changes(int $limit = 100): array
    {
        return RateChange::query()->orderByDesc('id')->limit($limit)->get()
            ->map(fn (RateChange $row): array => [
                'date' => $row->rate_date->toDateString(),
                'old_rate' => $row->old_rate,
                'new_rate' => $row->new_rate,
                'changed_by' => $row->changed_by === null ? null : User::query()->whereKey($row->changed_by)->value('name'),
                'changed_at' => $row->created_at->toIso8601String(),
            ])->all();
    }
}
