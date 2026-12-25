<?php

namespace App\Models;

use App\Models\Concerns\BelongsToConference;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** The reference number sequence of one conference and year (L112); see App\Services\ReferenceSequence. */
class ReferenceCounter extends Model
{
    use BelongsToConference, SoftDeletes;

    protected $table = 'reference_counters';

    protected $guarded = ['id', 'created_at', 'updated_at', 'deleted_at'];

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'last_value' => 'integer',
        ];
    }
}
