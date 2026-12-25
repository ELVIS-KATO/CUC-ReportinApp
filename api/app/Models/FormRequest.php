<?php

namespace App\Models;

use App\Models\Concerns\BelongsToConference;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A unit's request to the IT admin (D4, L142, L155): a new form, a change, a retirement or a ticks
 * change. Status flow: open → building → in_review → approved → published, with the side exits
 * declined (IT admin) and withdrawn (the unit). A closed request takes no further action.
 */
class FormRequest extends Model
{
    use BelongsToConference, SoftDeletes;

    public const KINDS = ['new', 'change', 'retire', 'settings'];

    public const OPEN = 'open';

    public const BUILDING = 'building';

    public const IN_REVIEW = 'in_review';

    public const APPROVED = 'approved';

    public const PUBLISHED = 'published';

    public const DECLINED = 'declined';

    public const WITHDRAWN = 'withdrawn';

    /** Statuses that take no further action (`409 request_closed`). */
    public const CLOSED = [self::DECLINED, self::WITHDRAWN, self::PUBLISHED];

    protected $table = 'form_requests';

    protected $guarded = ['id', 'created_at', 'updated_at', 'deleted_at'];

    protected function casts(): array
    {
        return ['decided_at' => 'datetime'];
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'unit_id');
    }

    public function form(): BelongsTo
    {
        return $this->belongsTo(Form::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function files(): HasMany
    {
        return $this->hasMany(FormRequestFile::class);
    }

    public function isClosed(): bool
    {
        return in_array($this->status, self::CLOSED, true);
    }
}
