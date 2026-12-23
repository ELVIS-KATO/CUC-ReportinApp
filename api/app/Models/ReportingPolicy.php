<?php

namespace App\Models;

use App\Models\Concerns\BelongsToConference;
use App\Services\ReportingRules;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** One effective-dated reporting rule, per cycle or per form (D33–D35). Read through App\Services\ReportingRules. */
class ReportingPolicy extends Model
{
    use BelongsToConference, SoftDeletes;

    protected $table = 'reporting_policies';

    protected $guarded = ['id', 'alive_key', 'policy_key', 'created_at', 'updated_at', 'deleted_at'];

    /** A written row must be seen by the rest of the request (ReportingRules reads each key once). */
    protected static function booted(): void
    {
        static::saved(fn () => ReportingRules::forget());
        static::deleted(fn () => ReportingRules::forget());
        static::restored(fn () => ReportingRules::forget());
    }

    protected function casts(): array
    {
        return ['value' => 'json', 'effective_from' => 'date'];
    }

    public function form(): BelongsTo
    {
        return $this->belongsTo(Form::class);
    }
}
