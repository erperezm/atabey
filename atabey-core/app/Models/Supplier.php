<?php

namespace App\Models;

use App\Audit\Audited;
use App\Projects\BelongsToProject;
use Illuminate\Database\Eloquent\Model;

/**
 * Someone a project buys from, identified by cédula or RNC (ATB-4.1).
 *
 * @property int $id
 * @property int $project_id
 * @property string $document_type 'cedula' or 'rnc'
 * @property string $document_number Digits only
 * @property string $name
 * @property string|null $contact_name
 * @property string|null $phone
 * @property string|null $email
 * @property string $currency 'DOP' or 'USD'
 * @property int $credit_days
 * @property int|null $lead_time_days
 * @property bool $active
 */
class Supplier extends Model
{
    use Audited, BelongsToProject;

    /** @var list<string> */
    protected $fillable = [
        'document_type', 'document_number', 'name', 'contact_name', 'phone', 'email',
        'currency', 'credit_days', 'lead_time_days', 'active',
    ];

    protected function auditLogName(): string
    {
        return 'suppliers';
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['active' => 'boolean', 'credit_days' => 'integer', 'lead_time_days' => 'integer'];
    }
}
