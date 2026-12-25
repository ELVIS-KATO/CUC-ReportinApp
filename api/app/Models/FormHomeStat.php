<?php

namespace App\Models;

use App\Models\Concerns\BelongsToConference;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A figure of a form shown on its owner's Home (D41, L149), kept outside the version like the
 * ticks. Fields of a giving section can never be chosen (D2).
 */
class FormHomeStat extends Model
{
    use BelongsToConference, SoftDeletes;

    public const KINDS = ['kpi', 'line', 'bars_zone', 'bars_district', 'donut'];

    public const TOTALS = ['sum', 'average', 'latest'];

    protected $table = 'form_home_stats';

    protected $guarded = ['id', 'created_at', 'updated_at', 'deleted_at'];

    protected function casts(): array
    {
        return ['label' => 'array', 'active' => 'boolean', 'sort' => 'integer'];
    }

    public function form(): BelongsTo
    {
        return $this->belongsTo(Form::class);
    }
}
