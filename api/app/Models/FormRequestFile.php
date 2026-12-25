<?php

namespace App\Models;

use App\Models\Concerns\BelongsToConference;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A paper scan attached to a form request (D4): JPEG, PNG or PDF, stored privately. */
class FormRequestFile extends Model
{
    use BelongsToConference, SoftDeletes;

    protected $table = 'form_request_files';

    protected $guarded = ['id', 'created_at', 'updated_at', 'deleted_at'];

    public function request(): BelongsTo
    {
        return $this->belongsTo(FormRequest::class, 'form_request_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
