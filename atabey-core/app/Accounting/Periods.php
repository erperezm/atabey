<?php

namespace App\Accounting;

use App\Models\AccountingPeriod;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Closed months of the books of the current project (ATB-16.6). The journal asks it before it posts
 * or undoes anything, so every document that touches the books — sales, purchases, payments,
 * expenses, shrinkage, manual entries and their voids — is held back by one rule in one place.
 */
final class Periods
{
    /**
     * The closed months of the project, newest first, as `YYYY-MM`.
     *
     * @return list<string>
     */
    public function closed(): array
    {
        return AccountingPeriod::query()->orderByDesc('month')->pluck('month')->values()->all();
    }

    public function isClosed(CarbonInterface $date): bool
    {
        return AccountingPeriod::query()->where('month', $date->format('Y-m'))->exists();
    }

    /**
     * Refuses a posting dated in a closed month. The error reads as a validation error (422) so a
     * screen shows it where the date is, and the operation is rolled back with its transaction.
     *
     * @throws ValidationException
     */
    public function assertOpen(CarbonInterface $date): void
    {
        if ($this->isClosed($date)) {
            throw ValidationException::withMessages(['period' => [__('accounts.period_closed', ['month' => $date->format('Y-m')])]]);
        }
    }

    /**
     * Declares a month closed. Only a month that has ended can be closed, so today's entries are
     * never locked out.
     *
     * @throws ValidationException
     */
    public function close(string $month, ?int $userId): AccountingPeriod
    {
        $end = Carbon::parse($month.'-01', config('app.timezone'))->endOfMonth();
        if ($end->gte(Carbon::now(config('app.timezone')))) {
            throw ValidationException::withMessages(['month' => [__('accounts.period_not_ended')]]);
        }
        if (in_array($month, $this->closed(), true)) {
            throw ValidationException::withMessages(['month' => [__('accounts.period_already_closed')]]);
        }

        $period = new AccountingPeriod(['month' => $month, 'closed_by' => $userId]);
        $period->forceFill(['closed_at' => now()])->save();

        return $period;
    }

    /** Opens a closed month again; the audit log keeps who did it. */
    public function reopen(string $month): bool
    {
        return AccountingPeriod::query()->where('month', $month)->get()->each->delete()->isNotEmpty();
    }
}
