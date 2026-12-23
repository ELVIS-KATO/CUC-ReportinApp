<?php

namespace App\Models;

use App\Models\Concerns\BelongsToConference;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** One receiving unit's receipt of a report (D74, D75): manual, or automatic on first open. */
class SubmissionReceipt extends Model
{
    use BelongsToConference, SoftDeletes;

    protected $table = 'submission_receipts';

    protected $guarded = ['id', 'alive_key', 'created_at', 'updated_at', 'deleted_at'];

    protected function casts(): array
    {
        return ['received_at' => 'datetime'];
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'department_id');
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }
}
