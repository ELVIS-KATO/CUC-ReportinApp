<?php

namespace App\Models;

use App\Models\Concerns\BelongsToConference;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use LogicException;

/**
 * The owner's decision on a version in review (D27, L141, L148): `approved` or
 * `changes_requested`, bound to the checksum of the definition decided on. Append-only: a row is
 * never updated or deleted, so the history of every approval stays as it was given.
 */
class FormVersionApproval extends Model
{
    use BelongsToConference, SoftDeletes;

    public const APPROVED = 'approved';

    public const CHANGES_REQUESTED = 'changes_requested';

    protected $table = 'form_version_approvals';

    protected $guarded = ['id', 'created_at', 'updated_at', 'deleted_at'];

    protected function casts(): array
    {
        return ['applies_to_current_period' => 'boolean', 'decided_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Form version approvals are append-only.'));
        static::deleting(fn () => throw new LogicException('Form version approvals are append-only.'));
    }

    public function formVersion(): BelongsTo
    {
        return $this->belongsTo(FormVersion::class);
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'decided_unit_id');
    }
}
