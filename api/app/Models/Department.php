<?php

namespace App\Models;

use App\Models\Concerns\BelongsToConference;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A unit: a department (kind `department`) or an officer's office (kind `office`), D27. */
class Department extends Model
{
    use BelongsToConference, SoftDeletes;

    public const KIND_DEPARTMENT = 'department';

    public const KIND_OFFICE = 'office';

    protected $table = 'departments';

    /** Generated and system columns are never mass-assigned. */
    protected $guarded = ['id', 'alive_key', 'conference_key', 'subject_key', 'active_pastor_district', 'created_at', 'updated_at', 'deleted_at'];

    #[Scope]
    protected function departmentsOnly(Builder $query): void
    {
        $query->where('kind', self::KIND_DEPARTMENT);
    }

    /** Legacy membership rows (frozen after p1; read postings instead). */
    public function members(): HasMany
    {
        return $this->hasMany(DepartmentUser::class);
    }

    public function postings(): HasMany
    {
        return $this->hasMany(Posting::class, 'department_id')->where('post_type', Posting::TYPE_UNIT);
    }

    public function isOffice(): bool
    {
        return $this->kind === self::KIND_OFFICE;
    }
}
