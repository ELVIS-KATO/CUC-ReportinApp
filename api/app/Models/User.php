<?php

namespace App\Models;

use App\Notifications\ResetPasswordNotification;
use App\Support\Access;
use App\Support\Settings\Settings;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\RoutesNotifications;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Contracts\Permission;
use Spatie\Permission\Traits\HasRoles;

/**
 * Not tenant-scoped by a global scope: sign-in must find an account before any conference is known,
 * and the Platform Owner has none. Services scope user queries to the conference explicitly.
 */
class User extends Authenticatable
{
    // RoutesNotifications: mail notifications only (password reset). In-app notifications are
    // AppNotification rows, so the database-notification relations of Notifiable are not used.
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, RoutesNotifications, SoftDeletes;

    use HasRoles {
        hasPermissionTo as private spatieHasPermissionTo;
    }

    /** `suspended` (L246.4): until `suspended_until`, with `suspension_reason`; see App\Services\Accounts\Suspensions. */
    public const STATUSES = ['pending', 'approved', 'rejected', 'deactivated', 'suspended'];

    /**
     * The second step's columns (L238) are written only through App\Services\Auth\SecondStep, with
     * forceFill, never from request input.
     */
    protected $guarded = [
        'id', 'conference_key', 'alive_key', 'created_at', 'updated_at', 'deleted_at',
        'totp_secret', 'totp_confirmed_at', 'totp_last_step', 'totp_pending_secret', 'totp_pending_until',
        'totp_pending_attempts', 'recovery_codes', 'email_fallback_blocked_until',
    ];

    protected $hidden = ['password', 'remember_token', 'totp_secret', 'totp_pending_secret', 'recovery_codes'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'lite_look' => 'boolean',
            'must_change_password' => 'boolean',
            'password_temporary_until' => 'datetime',
            'policy_accepted_at' => 'datetime',
            'last_login_at' => 'datetime',
            'decided_at' => 'datetime',
            'suspended_until' => 'date',
            // L238: the authenticator secret is encrypted with the app key; recovery codes are hashes.
            'totp_secret' => 'encrypted',
            'totp_confirmed_at' => 'datetime',
            'totp_last_step' => 'integer',
            'totp_pending_secret' => 'encrypted',
            'totp_pending_until' => 'datetime',
            'totp_pending_attempts' => 'integer',
            'recovery_codes' => 'array',
            'email_fallback_blocked_until' => 'datetime',
        ];
    }

    public function conference(): BelongsTo
    {
        return $this->belongsTo(Conference::class);
    }

    /**
     * D101 (Q33, L342.3): the conference a global system owner reads in this request, set only by
     * the OwnerReading middleware on a reading route. Never stored.
     */
    private ?int $readingConferenceId = null;

    /**
     * `conference_id` as stored; for a global system owner on a reading route (OwnerReading), the
     * conference read, so the read paths find its reports as an officer's would. Eloquent saves
     * the stored attribute only, so this never reaches the database.
     *
     * So it answers "which conference does this request read", never "which team holds the
     * account's roles" or "is this a global account": those must use teamId(), isGlobal() or
     * storedConferenceId(), which read the stored value (L347 F1).
     */
    protected function conferenceId(): Attribute
    {
        return Attribute::get(fn (mixed $value) => $value ?? $this->readingConferenceId);
    }

    /** OwnerReading: this request reads $conferenceId, read-only (D101). */
    public function readAs(int $conferenceId): void
    {
        $this->readingConferenceId = $conferenceId;
    }

    /** No conference stored: a system owner (global), whatever this request reads. */
    public function isGlobal(): bool
    {
        $attributes = $this->getAttributes();

        return array_key_exists('conference_id', $attributes) && $attributes['conference_id'] === null;
    }

    /** The spatie team of the account's own roles: its stored conference, 0 for a global account. */
    public function teamId(): int
    {
        return $this->storedConferenceId() ?? 0;
    }

    /** The account's own conference as stored (null for a global account), whatever this request reads. */
    public function storedConferenceId(): ?int
    {
        $stored = $this->getAttributes()['conference_id'] ?? null;

        return $stored === null ? null : (int) $stored;
    }

    /**
     * D101 (L342.3): the conference a global system owner reads reports of, the home conference
     * (the first active one that is not the demo, D6), while its role holds `reports.view.all`;
     * null for every other account. Read from the grant tables, so it does not depend on the team
     * id set.
     */
    public function ownerReadingConferenceId(): ?int
    {
        if (! $this->isGlobal() || $this->getKey() === null) {
            return null;
        }
        $reads = $this->rememberPosting('owner_reads', fn () => DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->join('role_has_permissions', 'role_has_permissions.role_id', '=', 'roles.id')
            ->join('permissions', 'permissions.id', '=', 'role_has_permissions.permission_id')
            ->where('model_has_roles.model_type', self::class)->where('model_has_roles.model_id', $this->getKey())
            ->where('roles.name', Access::SYSTEM_OWNER)->where('permissions.name', 'reports.view.all')->exists());

        return $reads ? Settings::instance()->homeConferenceId() : null;
    }

    public function postings(): HasMany
    {
        return $this->hasMany(Posting::class);
    }

    /**
     * Read-only memo of this user's posting, delegation and seat lookups, on only inside
     * withPostingMemo(). Null outside it: every call reads the database again, so a write is
     * always seen.
     *
     * @var array<string, mixed>|null
     */
    private ?array $postingMemo = null;

    /**
     * Runs $callback with the user's postings, delegations and seats read once each. For read-only
     * endpoints that check fill and view rights for a whole list of forms (My Forms, the dashboard,
     * the profile summary, the reports list); nothing inside may change postings or delegations.
     */
    public function withPostingMemo(callable $callback): mixed
    {
        if ($this->postingMemo !== null) {
            return $callback();
        }
        $this->postingMemo = [];
        try {
            return $callback();
        } finally {
            $this->postingMemo = null;
        }
    }

    /** $resolve's value, read once while withPostingMemo() runs (collections are copied out). */
    public function rememberPosting(string $key, callable $resolve): mixed
    {
        if ($this->postingMemo === null) {
            return $resolve();
        }
        if (! array_key_exists($key, $this->postingMemo)) {
            $this->postingMemo[$key] = $resolve();
        }
        $value = $this->postingMemo[$key];

        return $value instanceof Collection ? clone $value : $value;
    }

    /**
     * Inside withPostingMemo(): every current posting of the user, read in one query and shared by
     * the zone, district, church, unit and pastorate lookups below. Null outside it.
     */
    private function memoCurrentPostings(): ?Collection
    {
        if ($this->postingMemo === null) {
            return null;
        }

        return $this->postingMemo['current_postings'] ??= $this->postings()->current()->get();
    }

    /**
     * Every current posting of the user: the memo's inside withPostingMemo() (no query), else read.
     *
     * @return Collection<int, Posting>
     */
    public function currentPostingList(): Collection
    {
        return $this->memoCurrentPostings() ?? $this->postings()->current()->get();
    }

    /** @param Collection<int, Posting> $postings */
    private static function postingIds(Collection $postings, string $column): Collection
    {
        return $postings->pluck($column)->filter()->map(fn ($id) => (int) $id)->unique()->values();
    }

    /** The district pastor and associate postings among $postings (Posting::activePastorate). */
    private static function pastorateOf(Collection $postings): Collection
    {
        return $postings->where('post_type', Posting::TYPE_DISTRICT)->whereIn('position', Posting::PASTOR_POSITIONS)->values();
    }

    /** Does the user hold a current district pastor or associate posting? */
    public function hasActivePastorate(): bool
    {
        $all = $this->memoCurrentPostings();

        return $all !== null ? self::pastorateOf($all)->isNotEmpty() : $this->postings()->activePastorate()->exists();
    }

    /** The user's current district pastor or associate posting, with its district. */
    public function activePastoratePosting(): ?Posting
    {
        $all = $this->memoCurrentPostings();
        if ($all === null) {
            return $this->postings()->activePastorate()->with('district')->first();
        }

        return $this->rememberPosting('pastorate_posting', fn () => self::pastorateOf($all)->first()?->loadMissing('district'));
    }

    /** Current postings of one type (district, church, zone, unit). */
    public function currentPostings(string $type): HasMany
    {
        return $this->postings()->current()->where('post_type', $type);
    }

    /** Zones and stations this user currently leads (D38). */
    public function currentZoneIds(): Collection
    {
        $all = $this->memoCurrentPostings();

        return self::postingIds($all !== null ? $all->where('post_type', Posting::TYPE_ZONE) : $this->currentPostings(Posting::TYPE_ZONE)->get(['zone_id']), 'zone_id');
    }

    /**
     * The zones (type `zone`) this user currently leads: where reports.fill.zone takes effect. A
     * station director leads a station and fills nothing (D38, L177).
     */
    public function currentFillZoneIds(): Collection
    {
        $ids = $this->currentZoneIds();
        if ($ids->isEmpty()) {
            return $ids;
        }

        return $this->rememberPosting('fill_zones', fn () => Zone::withoutGlobalScope('conference')->where('conference_id', $this->conference_id)->whereIn('id', $ids)->where('type', 'zone')
            ->pluck('id')->map(fn ($id) => (int) $id)->values());
    }

    /** Districts this user currently pastors (district pastor or associate). */
    public function currentDistrictIds(): Collection
    {
        $all = $this->memoCurrentPostings();

        return self::postingIds($all !== null ? self::pastorateOf($all) : $this->postings()->activePastorate()->get(['district_id']), 'district_id');
    }

    /** Churches where this user is currently treasurer or assistant treasurer (D63). */
    public function currentChurchIds(): Collection
    {
        $all = $this->memoCurrentPostings();

        return self::postingIds($all !== null ? $all->where('post_type', Posting::TYPE_CHURCH) : $this->currentPostings(Posting::TYPE_CHURCH)->get(['church_id']), 'church_id');
    }

    /** Units (departments and offices) this user currently holds a posting in (D40). */
    public function currentUnitIds(): Collection
    {
        $all = $this->memoCurrentPostings();

        return self::postingIds($all !== null ? $all->where('post_type', Posting::TYPE_UNIT) : $this->currentPostings(Posting::TYPE_UNIT)->get(['department_id']), 'department_id');
    }

    public function delegations(): HasMany
    {
        return $this->hasMany(Delegation::class);
    }

    /** Laravel's password broker calls this; the queued email links to the web app (D61). */
    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        $this->notify(new ResetPasswordNotification($token));
    }

    /**
     * Does this account hold the IT admin or system owner role, in any team? Read straight from
     * model_has_roles so the answer does not depend on the team id currently set (system owners are
     * global). Such accounts never take a report role, a delegation or an assistant seat (D19, D62).
     */
    public function holdsAdminRole(): bool
    {
        return $this->rememberPosting('admin_role', fn () => DB::table('model_has_roles')->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('model_has_roles.model_type', self::class)->where('model_has_roles.model_id', $this->id)
            ->whereIn('roles.name', Access::ADMIN_ROLES)->exists());
    }

    public function isApproved(): bool
    {
        return $this->status === 'approved';
    }

    /**
     * Officer assistants hold the full role grant, but each officer_assistants row narrows it:
     * a permission that comes only from the officer_assistant role passes only when some granting
     * officer's permissions JSON lists it. A null JSON means "the role grant" (default read +
     * export). With no live row (never seated through /admin/assistants, or revoked) the role
     * grants nothing: fail closed. Permissions from the user's other roles are unaffected.
     */
    public function hasPermissionTo($permission, $guardName = null): bool
    {
        if (! $this->spatieHasPermissionTo($permission, $guardName)) {
            return false;
        }
        if (! $this->hasRole(Access::OFFICER_ASSISTANT)) {
            return true;
        }
        $model = $this->filterPermission($permission, $guardName);
        if ($this->hasDirectPermission($model)) {
            return true;
        }
        $otherRoles = $model->roles->reject(fn ($role) => $role->name === Access::OFFICER_ASSISTANT);
        if ($otherRoles->isNotEmpty() && $this->hasRole($otherRoles)) {
            return true;
        }

        // Read across the tenant scope by the user's own conference, so the answer does not depend
        // on the conference currently in context.
        return $this->rememberPosting('assistant_seats', fn () => OfficerAssistant::withoutGlobalScope('conference')
            ->where('conference_id', $this->conference_id)
            ->where('assistant_user_id', $this->id)
            // L265.2: a seat the officer has not confirmed grants nothing.
            ->where('confirmation', OfficerAssistant::CONFIRMED)
            ->pluck('permissions'))
            ->flatMap(fn (?array $json) => $json ?? Access::grants()[Access::OFFICER_ASSISTANT])
            ->contains($model->name);
    }

    /** Permissions after officer-assistant narrowing — what /me and the app should gate on. */
    public function effectivePermissions(): Collection
    {
        return $this->getAllPermissions()->pluck('name')
            ->filter(fn (string $name) => $this->hasPermissionTo($name))
            ->values();
    }
}
