<?php

namespace App\Models;

use App\Audit\Audited;
use App\Printing\PrintFormat;
use App\Printing\PrintJobStatus;
use App\Projects\BelongsToProject;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An invoice to be printed by one print agent (ATB-13.14).
 *
 * @property int $id
 * @property int $project_id
 * @property int $sale_id
 * @property int $print_agent_id
 * @property PrintJobStatus $status
 * @property PrintFormat $format
 * @property int $attempts
 * @property bool $is_copy
 * @property Carbon|null $claimed_at
 * @property Carbon|null $queued_at
 * @property Carbon|null $finished_at
 * @property string|null $error
 * @property int|null $created_by
 * @property Carbon|null $created_at
 */
class PrintJob extends Model
{
    use Audited, BelongsToProject;

    /** @var list<string> */
    protected $fillable = ['sale_id', 'print_agent_id', 'status', 'format', 'is_copy', 'attempts', 'claimed_at', 'queued_at', 'finished_at', 'error'];

    protected function auditLogName(): string
    {
        return 'print_jobs';
    }

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'status' => PrintJobStatus::class,
            'format' => PrintFormat::class,
            'is_copy' => 'boolean',
            'claimed_at' => 'datetime',
            'queued_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Sale, $this>
     */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    /**
     * @return BelongsTo<PrintAgent, $this>
     */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(PrintAgent::class, 'print_agent_id');
    }
}
