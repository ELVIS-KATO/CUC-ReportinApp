<?php

namespace App\Models;

use App\Models\Concerns\BelongsToConference;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** The treasurer's or the pastor's confirmation of a treasury report (D3). */
class SubmissionSignoff extends Model
{
    use BelongsToConference, SoftDeletes;

    protected $table = 'submission_signoffs';

    protected $guarded = ['id', 'created_at', 'updated_at', 'deleted_at'];

    protected function casts(): array
    {
        return ['signed_at' => 'datetime', 'cleared_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
