<?php

namespace App\Models;

use App\Models\Concerns\BelongsToConference;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** One saved translation override (D43, L10): app label, term or form label, per language. */
class Translation extends Model
{
    use BelongsToConference, SoftDeletes;

    public const NAMESPACES = ['app', 'term', 'form'];

    protected $table = 'translations';

    /** Generated and system columns are never mass-assigned. */
    protected $guarded = ['id', 'alive_key', 'scope_key', 'created_at', 'updated_at', 'deleted_at'];

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
