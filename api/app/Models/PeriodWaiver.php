<?php

namespace App\Models;

use App\Models\Concerns\BelongsToConference;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * An officer's written-off month: the district needn't produce that period's
 * form, and the quarter-end forms treat the month as complete.
 */
class PeriodWaiver extends Model
{
    use BelongsToConference, SoftDeletes;

    protected $table = 'period_waivers';

    protected $guarded = ['id', 'alive_key', 'conference_key', 'subject_key', 'created_at', 'updated_at', 'deleted_at'];

    protected function casts(): array
    {
        return ['granted_at' => 'datetime'];
    }

    public function district(): BelongsTo
    {
        return $this->belongsTo(District::class);
    }

    public function zone(): BelongsTo
    {
        return $this->belongsTo(Zone::class);
    }

    public function church(): BelongsTo
    {
        return $this->belongsTo(Church::class);
    }

    public function form(): BelongsTo
    {
        return $this->belongsTo(Form::class);
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(Period::class);
    }

    public function granter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'granted_by');
    }
}
