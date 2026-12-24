<?php

namespace App\Models;

use App\Models\Concerns\BelongsToConference;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Submission extends Model
{
    use BelongsToConference, SoftDeletes;

    protected $table = 'submissions';

    /** Generated and system columns are never mass-assigned. */
    protected $guarded = ['id', 'alive_key', 'conference_key', 'subject_key', 'active_pastor_district', 'created_at', 'updated_at', 'deleted_at'];

    protected function casts(): array
    {
        return [
            'answers' => 'array',
            'is_late' => 'boolean',
            'completeness_pct' => 'decimal:2',
            'submitted_at' => 'datetime',
            'received_at' => 'datetime',
            'first_submitted_at' => 'datetime',
            'edit_window_ends_at' => 'datetime',
            'last_edited_at' => 'datetime',
            'finalised_at' => 'datetime',
        ];
    }

    public function form(): BelongsTo
    {
        return $this->belongsTo(Form::class);
    }

    public function formVersion(): BelongsTo
    {
        return $this->belongsTo(FormVersion::class);
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(Period::class);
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

    public function firstSubmitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'first_submitted_by');
    }

    public function lastEditor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'last_edited_by');
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(SubmissionReceipt::class);
    }

    public function changes(): HasMany
    {
        return $this->hasMany(SubmissionChange::class);
    }

    public function signoffs(): HasMany
    {
        return $this->hasMany(SubmissionSignoff::class);
    }

    /** True while the sender's edit window (D26, D35) is open. */
    public function editWindowOpen(): bool
    {
        return $this->status === 'submitted' && $this->edit_window_ends_at !== null && $this->edit_window_ends_at->isFuture();
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    /** Who marked the report received (the paper's "Date received", L123). */
    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function conference(): BelongsTo
    {
        return $this->belongsTo(Conference::class);
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(SubmissionRevision::class);
    }

    public function metrics(): HasMany
    {
        return $this->hasMany(Metric::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(Attachment::class);
    }

    /** Per-church row status (church_monthly): not_started|in_progress|filled. */
    public function rows(): HasMany
    {
        return $this->hasMany(SubmissionRow::class);
    }

    public function displayName(): string
    {
        return $this->form->display_name ?? $this->form->name;
    }
}
