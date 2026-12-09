<?php

namespace App\Models;

use App\Audit\Audited;
use App\Printing\AgentStatus;
use App\Printing\PrintFormat;
use App\Projects\BelongsToProject;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A program that prints for a project from the computer a printer is plugged into (ATB-13.13,
 * ADR 0019). It is paired once with a one-time code and then identifies itself with a token. Only
 * hashes of the code and the token are stored.
 *
 * @property int $id
 * @property int $project_id
 * @property string $alias
 * @property PrintFormat $format
 * @property string|null $pairing_code_hash
 * @property Carbon|null $pairing_expires_at
 * @property string|null $token_hash
 * @property Carbon|null $paired_at
 * @property Carbon|null $last_seen_at
 * @property Carbon|null $offline_alerted_at
 * @property Carbon|null $revoked_at
 * @property int|null $created_by
 */
class PrintAgent extends Model
{
    use Audited, BelongsToProject;

    /** @var list<string> */
    protected $fillable = ['alias', 'format'];

    protected function auditLogName(): string
    {
        return 'print_agents';
    }

    /**
     * Hashes are secrets in all but name, and the heartbeat would fill the log every few seconds.
     *
     * @return list<string>
     */
    protected function auditExcept(): array
    {
        return ['pairing_code_hash', 'token_hash', 'last_seen_at', 'offline_alerted_at'];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'format' => PrintFormat::class,
            'pairing_expires_at' => 'datetime',
            'paired_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'offline_alerted_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    /** Where the agent stands: waiting for its code to be used, paired, or cut off. */
    public function status(): AgentStatus
    {
        if ($this->revoked_at !== null) {
            return AgentStatus::Revoked;
        }
        if ($this->token_hash !== null) {
            return AgentStatus::Paired;
        }

        return $this->pairing_expires_at !== null && $this->pairing_expires_at->isFuture()
            ? AgentStatus::Pending
            : AgentStatus::Expired;
    }

    /** A paired agent that called in during the last few seconds. */
    public function isOnline(): bool
    {
        return $this->status() === AgentStatus::Paired
            && $this->last_seen_at !== null
            && $this->last_seen_at->gt(Carbon::now()->subSeconds((int) config('printing.online_seconds')));
    }
}
