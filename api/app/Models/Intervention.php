<?php

namespace App\Models;

use App\Models\Concerns\BelongsToConference;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A recipient-approved, time-limited, read-only look at one report by the IT admin or a system owner (D62). */
class Intervention extends Model
{
    use BelongsToConference, SoftDeletes;

    protected $table = 'interventions';

    protected $guarded = ['id', 'created_at', 'updated_at', 'deleted_at'];

    protected function casts(): array
    {
        return ['decided_at' => 'datetime', 'expires_at' => 'datetime'];
    }

    public function submission(): BelongsTo
    {
        return $this->belongsTo(Submission::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function isLive(): bool
    {
        return $this->status === 'approved' && $this->expires_at !== null && $this->expires_at->isFuture();
    }
}
