<?php

namespace App\Models\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * For documents that are never deleted when they were a mistake but voided with a reason
 * (ATB-9.1). Needs the columns `voided_at`, `voided_by` and `void_reason`, and `voided_at`
 * cast as a date by the model.
 *
 * @property Carbon|null $voided_at
 * @property int|null $voided_by
 * @property string|null $void_reason
 * @property-read User|null $voider
 */
trait CanBeVoided
{
    public function isVoided(): bool
    {
        return $this->voided_at !== null;
    }

    /** Marks the document as voided; the caller has already put the goods back. */
    public function markVoided(?int $userId, string $reason): void
    {
        $this->forceFill(['voided_at' => Carbon::now(), 'voided_by' => $userId, 'void_reason' => $reason])->save();
    }

    /** @return BelongsTo<User, $this> */
    public function voider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    /**
     * What a screen needs to show about the void, or null for a document that stands.
     *
     * @return array{at: string|null, by: string|null, reason: string|null}|null
     */
    public function voidSummary(): ?array
    {
        if (! $this->isVoided()) {
            return null;
        }

        return ['at' => $this->voided_at?->toIso8601String(), 'by' => $this->voider?->name, 'reason' => $this->void_reason];
    }
}
