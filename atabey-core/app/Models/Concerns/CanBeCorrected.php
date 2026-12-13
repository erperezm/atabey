<?php

namespace App\Models\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * For confirmed documents an admin can correct without the operator redoing everything
 * (ATB-9.5). Needs the columns `corrected_at`, `corrected_by` and `correct_reason`, and
 * `corrected_at` cast as a date by the model. Only the last correction is kept on the row; the
 * audit log has the values of every one.
 *
 * @property Carbon|null $corrected_at
 * @property int|null $corrected_by
 * @property string|null $correct_reason
 * @property-read User|null $corrector
 */
trait CanBeCorrected
{
    public function markCorrected(?int $userId, string $reason): void
    {
        $this->forceFill(['corrected_at' => Carbon::now(), 'corrected_by' => $userId, 'correct_reason' => $reason])->save();
    }

    /** @return BelongsTo<User, $this> */
    public function corrector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'corrected_by');
    }

    /**
     * What a screen needs to show about the last correction, or null when there was none.
     *
     * @return array{at: string|null, by: string|null, reason: string|null}|null
     */
    public function correctionSummary(): ?array
    {
        if ($this->corrected_at === null) {
            return null;
        }

        return ['at' => $this->corrected_at->toIso8601String(), 'by' => $this->corrector?->name, 'reason' => $this->correct_reason];
    }
}
