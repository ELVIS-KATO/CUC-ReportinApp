<?php

namespace App\Models;

use App\Models\Concerns\BelongsToConference;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** "Ask to edit" a sent report after its window (D35). */
class EditRequest extends Model
{
    use BelongsToConference, SoftDeletes;

    protected $table = 'edit_requests';

    protected $guarded = ['id', 'created_at', 'updated_at', 'deleted_at'];

    protected function casts(): array
    {
        return ['decided_at' => 'datetime', 'grant_ends_at' => 'datetime'];
    }

    public function submission(): BelongsTo
    {
        return $this->belongsTo(Submission::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function isLiveGrant(): bool
    {
        return $this->status === 'granted' && $this->grant_ends_at !== null && $this->grant_ends_at->isFuture();
    }
}
