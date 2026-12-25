<?php

namespace App\Models;

use App\Casts\FormDefinitionCast;
use App\Exceptions\ImmutableVersionException;
use App\Models\Concerns\BelongsToConference;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * One version of a form definition. A version is a `draft` (the builder edits it), `in_review`
 * (frozen, waiting for the owner's approval) or `published`. `published_at` stays the source of
 * truth for the reads: a version with `published_at` null is the form's one unpublished version.
 *
 * A published version is never changed or deleted (D45, L106): the model guard below refuses it
 * with `409 version_immutable`, whatever path the change comes from.
 */
class FormVersion extends Model
{
    use BelongsToConference, SoftDeletes;

    public const STATE_DRAFT = 'draft';

    public const STATE_IN_REVIEW = 'in_review';

    public const STATE_PUBLISHED = 'published';

    /** The columns that make up what reports were filled against; frozen once published. */
    public const FROZEN = [
        'definition', 'checksum', 'version', 'form_id', 'conference_id', 'cycle', 'subject_level',
        'applies_from', 'published_at', 'state',
    ];

    protected $table = 'form_versions';

    /** A new version is a draft until it is submitted for review or published. */
    protected $attributes = ['state' => self::STATE_DRAFT];

    /** Generated and system columns are never mass-assigned. */
    protected $guarded = ['id', 'alive_key', 'conference_key', 'subject_key', 'active_pastor_district', 'created_at', 'updated_at', 'deleted_at'];

    protected function casts(): array
    {
        return [
            'definition' => FormDefinitionCast::class,
            'published_at' => 'datetime',
            'applies_from' => 'date',
            'applies_to_current_period' => 'boolean',
            'submitted_at' => 'datetime',
            'staged_settings' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (FormVersion $version) {
            if ($version->getOriginal('published_at') !== null && $version->isDirty(self::FROZEN)) {
                throw new ImmutableVersionException;
            }
        });
        static::deleting(function (FormVersion $version) {
            if ($version->getOriginal('published_at') !== null) {
                throw new ImmutableVersionException;
            }
        });
    }

    public function form(): BelongsTo
    {
        return $this->belongsTo(Form::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(FormRequest::class, 'request_id');
    }

    /** The owner's decisions on this version, oldest first (append-only). */
    public function approvals(): HasMany
    {
        return $this->hasMany(FormVersionApproval::class)->orderBy('decided_at')->orderBy('id');
    }

    public function draftSaves(): HasMany
    {
        return $this->hasMany(FormDraftSave::class)->orderBy('seq');
    }

    public function isPublished(): bool
    {
        return $this->published_at !== null;
    }

    /**
     * The `checksum` column of a version: the SHA-256 of the definition as stored (its own key
     * order). The export file's checksum is the canonical one (App\Forms\CanonicalJson).
     */
    public static function checksumOf(array $definition): string
    {
        return hash('sha256', json_encode($definition, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /** The newest decision of the owner, or null. */
    public function latestApproval(): ?FormVersionApproval
    {
        return $this->hasMany(FormVersionApproval::class)->orderByDesc('decided_at')->orderByDesc('id')->first();
    }
}
