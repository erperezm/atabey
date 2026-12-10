<?php

namespace App\Models;

use App\Audit\Audited;
use App\Projects\BelongsToProject;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Someone a project sells to (ATB-4.2).
 *
 * @property int $id
 * @property int $project_id
 * @property string|null $document_type 'cedula' or 'rnc'
 * @property string|null $document_number Digits only
 * @property string $name
 * @property string|null $email
 * @property string|null $phone E.164
 * @property string|null $whatsapp E.164
 * @property string|null $telegram
 * @property list<string> $preferred_channels
 * @property int $credit_days
 * @property numeric-string|null $credit_limit Null: no limit
 * @property int|null $suspend_after_days Days overdue before credit is suspended; null: never
 * @property bool $active
 * @property bool $is_internal The project's own customer for internal use (ATB-4.3)
 */
class Customer extends Model
{
    use Audited, BelongsToProject;

    /** The channels a document can be delivered on. */
    public const CHANNELS = ['whatsapp', 'telegram', 'email'];

    /** @var list<string> */
    protected $fillable = [
        'document_type', 'document_number', 'name', 'email', 'phone', 'whatsapp', 'telegram',
        'preferred_channels', 'credit_days', 'credit_limit', 'suspend_after_days', 'active', 'is_internal',
    ];

    /**
     * Leaves out the internal-use customer; sales reports use it to show only real customers.
     *
     * @param  Builder<Customer>  $query
     */
    public function scopeExternal(Builder $query): void
    {
        $query->where('is_internal', false);
    }

    protected function auditLogName(): string
    {
        return 'customers';
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'preferred_channels' => 'array',
            'credit_days' => 'integer',
            'suspend_after_days' => 'integer',
            'active' => 'boolean',
            'is_internal' => 'boolean',
        ];
    }
}
