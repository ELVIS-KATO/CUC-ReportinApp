<?php

namespace App\Models;

use App\Models\Concerns\BelongsToConference;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A church's month or quarter an auditor marked "Audited" (L310.5): its reports are no longer edited.
 * L342.1: `awaiting` the Executive Treasurer, then `approved` (final) or `returned` with a reason;
 * a returned mark is soft-deleted, so every lock, which reads the live marks, lets go of it.
 */
class AuditedPeriod extends Model
{
    use BelongsToConference, SoftDeletes;

    public const AWAITING = 'awaiting';

    public const APPROVED = 'approved';

    public const RETURNED = 'returned';

    public const STATUSES = [self::AWAITING, self::APPROVED, self::RETURNED];

    protected $table = 'audited_periods';

    protected $guarded = ['id', 'alive_key', 'created_at', 'updated_at', 'deleted_at'];

    protected function casts(): array
    {
        return ['starts_on' => 'date:Y-m-d', 'ends_on' => 'date:Y-m-d', 'audited_at' => 'datetime', 'approved_at' => 'datetime', 'returned_at' => 'datetime'];
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function returner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'returned_by');
    }

    public function church(): BelongsTo
    {
        return $this->belongsTo(Church::class)->withTrashed();
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(Period::class);
    }

    public function auditor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'auditor_id');
    }
}
