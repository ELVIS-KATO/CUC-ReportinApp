<?php

namespace App\Models;

use App\Casts\FormDefinitionCast;
use App\Models\Concerns\BelongsToConference;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class FormVersion extends Model
{
    use BelongsToConference, SoftDeletes;

    protected $table = 'form_versions';

    /** Generated and system columns are never mass-assigned. */
    protected $guarded = ['id', 'alive_key', 'conference_key', 'subject_key', 'active_pastor_district', 'created_at', 'updated_at', 'deleted_at'];

    protected function casts(): array
    {
        return [
            'definition' => FormDefinitionCast::class,
            'published_at' => 'datetime',
            'applies_from' => 'date',
            'applies_to_current_period' => 'boolean',
        ];
    }

    public function form(): BelongsTo
    {
        return $this->belongsTo(Form::class);
    }
}
