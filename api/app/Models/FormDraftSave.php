<?php

namespace App\Models;

use App\Models\Concerns\BelongsToConference;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use LogicException;

/**
 * A definition an unpublished version held before a builder save replaced it (D45, L143). With
 * the version's current definition these rows are the draft's whole history. Append-only.
 * `definition` is kept as written (a plain JSON cast: it is history, not something the engine runs).
 */
class FormDraftSave extends Model
{
    use BelongsToConference, SoftDeletes;

    protected $table = 'form_draft_saves';

    protected $guarded = ['id', 'created_at', 'updated_at', 'deleted_at'];

    protected function casts(): array
    {
        return ['definition' => 'array'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Draft saves are append-only.'));
        static::deleting(fn () => throw new LogicException('Draft saves are append-only.'));
    }

    public function formVersion(): BelongsTo
    {
        return $this->belongsTo(FormVersion::class);
    }

    public function saver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'saved_by');
    }
}
