<?php

namespace App\Models;

use App\Models\Concerns\BelongsToConference;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** "Sent to" (recipient) or "Seen by" (viewer) row of a form, optionally for one section (D27, D74). */
class FormAudience extends Model
{
    use BelongsToConference, SoftDeletes;

    public const RECIPIENT = 'recipient';

    public const VIEWER = 'viewer';

    public const AUDIENCE_UNIT = 'unit';

    public const AUDIENCE_ZONE_LEADERS = 'zone_leaders';

    protected $table = 'form_audiences';

    protected $guarded = ['id', 'alive_key', 'audience_key', 'created_at', 'updated_at', 'deleted_at'];

    public function form(): BelongsTo
    {
        return $this->belongsTo(Form::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'department_id');
    }
}
