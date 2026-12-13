<?php

namespace App\Stats;

use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Turns what the dashboard asks for (a preset such as "this month", or two dates) into a
 * {@see Period} (ATB-14.2). Today is the day in the time zone of the business, and a period never
 * runs past today. The comparison period is the one of the same length just before it.
 */
class PeriodResolver
{
    /** The periods the dashboard offers without typing dates. */
    public const PRESETS = ['today', 'last_7_days', 'last_30_days', 'this_month', 'last_month', 'this_quarter', 'this_year', 'custom'];

    /** The longest period that can be asked for, in days, so a query stays cheap. */
    public const MAX_DAYS = 366;

    public function resolve(string $preset, ?string $from = null, ?string $to = null, ?Carbon $now = null): Period
    {
        $today = ($now ?? Carbon::now(config('app.timezone')))->copy()->startOfDay();

        $period = match ($preset) {
            'today' => new Period($today, $today->copy()),
            'last_7_days' => new Period($today->copy()->subDays(6), $today->copy()),
            'last_30_days' => new Period($today->copy()->subDays(29), $today->copy()),
            'this_month' => new Period($today->copy()->startOfMonth(), $today->copy()),
            'last_month' => new Period($today->copy()->subMonthNoOverflow()->startOfMonth(), $today->copy()->subMonthNoOverflow()->endOfMonth()->startOfDay()),
            'this_quarter' => new Period($today->copy()->startOfQuarter(), $today->copy()),
            'this_year' => new Period($today->copy()->startOfYear(), $today->copy()),
            'custom' => $this->custom($from, $to, $today),
            default => throw ValidationException::withMessages(['preset' => [__('stats.invalid_preset')]]),
        };

        if ($period->days() > self::MAX_DAYS) {
            throw ValidationException::withMessages(['to' => [__('stats.too_long', ['days' => self::MAX_DAYS])]]);
        }

        return $period;
    }

    private function custom(?string $from, ?string $to, Carbon $today): Period
    {
        if ($from === null || $to === null) {
            throw ValidationException::withMessages(['from' => [__('stats.dates_required')]]);
        }
        $start = Carbon::parse($from, config('app.timezone'))->startOfDay();
        $end = Carbon::parse($to, config('app.timezone'))->startOfDay();
        if ($end->lt($start)) {
            throw ValidationException::withMessages(['to' => [__('stats.dates_order')]]);
        }
        if ($end->gt($today)) {
            $end = $today->copy();
        }
        if ($start->gt($end)) {
            throw ValidationException::withMessages(['from' => [__('stats.dates_future')]]);
        }

        return new Period($start, $end);
    }
}
