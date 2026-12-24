<?php

namespace App\Models;

use App\Models\Concerns\BelongsToConference;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class SubmissionRevision extends Model
{
    use BelongsToConference, SoftDeletes;

    /** The actions that are a sent version of the report: each gets its own verify token (L112, D13). */
    public const SENT_ACTIONS = ['submit', 'resubmit', 'edit'];

    /** Length of a verify token: letters and digits only, so it sits in a URL as it is. */
    public const TOKEN_LENGTH = 32;

    protected $table = 'submission_revisions';

    /** Generated and system columns are never mass-assigned. */
    protected $guarded = ['id', 'alive_key', 'conference_key', 'subject_key', 'active_pastor_district', 'created_at', 'updated_at', 'deleted_at'];

    /** The verify token is a capability: it is never sent in a list or logged. */
    protected $hidden = ['verify_token'];

    protected function casts(): array
    {
        return [
            'snapshot' => 'array',
        ];
    }

    protected static function booted(): void
    {
        // Every sent version gets a random token, whoever creates the revision (L112).
        static::creating(function (SubmissionRevision $revision) {
            if (in_array($revision->action, self::SENT_ACTIONS, true) && $revision->verify_token === null) {
                $revision->verify_token = Str::random(self::TOKEN_LENGTH);
            }
        });
    }

    public function submission(): BelongsTo
    {
        return $this->belongsTo(Submission::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
