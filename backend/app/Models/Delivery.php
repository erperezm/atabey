<?php

namespace App\Models;

use App\Audit\Audited;
use App\Delivery\DeliveryChannel;
use App\Delivery\DeliveryStatus;
use App\Projects\BelongsToProject;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An invoice on its way to a customer on one channel, and what happened (ATB-13.8).
 *
 * @property int $id
 * @property int $project_id
 * @property int $sale_id
 * @property DeliveryChannel $channel
 * @property string $recipient
 * @property DeliveryStatus $status
 * @property int $attempts
 * @property Carbon|null $next_attempt_at
 * @property Carbon|null $sent_at
 * @property string|null $error
 * @property int|null $created_by
 * @property Carbon|null $created_at
 */
class Delivery extends Model
{
    use Audited, BelongsToProject;

    /** @var list<string> */
    protected $fillable = ['sale_id', 'channel', 'recipient', 'status', 'attempts', 'next_attempt_at', 'sent_at', 'error'];

    protected function auditLogName(): string
    {
        return 'deliveries';
    }

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'channel' => DeliveryChannel::class,
            'status' => DeliveryStatus::class,
            'next_attempt_at' => 'datetime',
            'sent_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Sale, $this>
     */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }
}
