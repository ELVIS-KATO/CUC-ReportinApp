<?php

namespace App\Services\Accounts;

use App\Exceptions\AppException;
use App\Models\Department;
use App\Models\Posting;
use App\Models\User;
use App\Notifications\SecurityNotification;
use App\Notifications\SystemAlertNotification;
use App\Services\AuditLogger;
use App\Services\Auth\SecondStep;
use App\Services\NotificationService;
use App\Services\OwnerAlerts;
use App\Services\Postings\PostingService;
use App\Support\Access;
use App\Support\Owner\PortalUrl;
use App\Support\Settings\Settings;
use Illuminate\Support\Facades\DB;

/**
 * Account control must not open report content (L241, G2, G3). An account that can read reports is
 * a key to their content, so:
 * - privileged accounts (the officers, IT admins and system owners) are created, reset, deactivated,
 *   reactivated and re-posted only by system owners (`accounts.privileged.manage`); others get
 *   `403 privileged_account`;
 * - every create, password reset, email change and posting change an IT admin makes on a content
 *   account tells its holder (`account_changed_by_admin`, in the app and by email) and is listed
 *   for the officers (`account.changed_by_admin`, read by GET /staff/account-changes).
 */
final class AccountControl
{
    /** Roles that make an account privileged (L241.1). */
    public const PRIVILEGED_ROLES = [Access::SYSTEM_OWNER, Access::IT_ADMIN, ...Access::OFFICERS];

    /**
     * Roles of content accounts (L241.2, L256.5): every other role that reads report content, the
     * church auditors included (phase 11, D51).
     */
    public const CONTENT_ROLES = [
        Access::DISTRICT_PASTOR, Access::ASSOCIATE_PASTOR, Access::ZONE_LEADER, Access::DEPARTMENTAL_DIRECTOR,
        Access::CHURCH_TREASURER, Access::OFFICER_ASSISTANT, Access::DELEGATED_USER,
        // Phase 11.
        Access::CHURCH_AUDITOR,
    ];

    /** The kinds of change listed on the officers' feed (and the notice's `change`). */
    public const CHANGES = ['created', 'password_reset', 'second_step_reset', 'email_changed', 'posting_changed', 'assistant_seated', 'delegation_granted', 'reactivated', 'registration_approved',
        // Phase 11 (L310.2): an IT admin's auditor assignment, confirmed by the Executive Treasurer.
        'auditor_assigned'];

    /** L283.3: the changes a system owner makes that are listed for the officers and told to the other owners. */
    public const OWNER_CHANGES = ['created', 'password_reset', 'second_step_reset', 'email_changed', 'posting_changed', 'reactivated'];

    public static function isPrivileged(User $user): bool
    {
        if (array_intersect(SecondStep::roleNames($user), self::PRIVILEGED_ROLES) !== [] || $user->holdsAdminRole()) {
            return true;
        }

        // An office posting gives an officer's role (PostingService::roleFor), active or still to start.
        return Posting::withoutGlobalScope('conference')->where('user_id', $user->id)->where('post_type', Posting::TYPE_UNIT)
            ->whereIn('status', ['active', 'pending'])
            ->whereIn('department_id', Department::withoutGlobalScope('conference')->where('kind', Department::KIND_OFFICE)->select('id'))
            ->exists();
    }

    /**
     * isPrivileged for many accounts at once (L265.4: no query per row): their privileged roles in
     * their own team, an admin role in any team, and office postings, in two queries.
     *
     * @param  iterable<User>  $users
     * @return array<int, true> the ids of the privileged ones
     */
    public static function privilegedIds(iterable $users): array
    {
        $users = collect($users)->keyBy('id');
        if ($users->isEmpty()) {
            return [];
        }
        $ids = $users->keys()->map(fn ($id) => (int) $id)->all();
        $out = [];
        $roles = DB::table('model_has_roles')->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('model_has_roles.model_type', User::class)->whereIn('model_has_roles.model_id', $ids)
            ->whereIn('roles.name', self::PRIVILEGED_ROLES)
            ->get(['model_has_roles.model_id', 'model_has_roles.conference_id', 'roles.name']);
        foreach ($roles as $role) {
            $id = (int) $role->model_id;
            $ownTeam = (int) $role->conference_id === ($users->get($id)?->teamId() ?? 0);
            if ($ownTeam || in_array($role->name, Access::ADMIN_ROLES, true)) {
                $out[$id] = true;
            }
        }
        $offices = Posting::withoutGlobalScope('conference')->whereIn('user_id', $ids)->where('post_type', Posting::TYPE_UNIT)
            ->whereIn('status', ['active', 'pending'])
            ->whereIn('department_id', Department::withoutGlobalScope('conference')->where('kind', Department::KIND_OFFICE)->select('id'))
            ->distinct()->pluck('user_id');
        foreach ($offices as $id) {
            $out[(int) $id] = true;
        }

        return $out;
    }

    public static function isContent(User $user): bool
    {
        return ! self::isPrivileged($user) && array_intersect(SecondStep::roleNames($user), self::CONTENT_ROLES) !== [];
    }

    public static function isPrivilegedRole(string $role): bool
    {
        return in_array($role, self::PRIVILEGED_ROLES, true);
    }

    /** A posting that would give an officer's role: any posting in an office (D27). */
    public static function isPrivilegedPosting(Posting $posting): bool
    {
        return in_array(PostingService::roleFor($posting), self::PRIVILEGED_ROLES, true);
    }

    public static function canManagePrivileged(?User $actor): bool
    {
        return $actor !== null && $actor->hasPermissionTo('accounts.privileged.manage');
    }

    /** `403 privileged_account` unless the caller may manage this account. */
    public static function assertCanManage(User $actor, User $target): void
    {
        if (self::isPrivileged($target) && ! self::canManagePrivileged($actor)) {
            throw AppException::forbidden('privileged_account');
        }
    }

    public static function assertCanGrantRole(User $actor, string $role): void
    {
        if (self::isPrivilegedRole($role) && ! self::canManagePrivileged($actor)) {
            throw AppException::forbidden('privileged_account');
        }
    }

    /** A posting in an office, or any posting of a privileged account. */
    public static function assertCanPost(User $actor, Posting $posting, ?User $holder = null): void
    {
        if (self::canManagePrivileged($actor)) {
            return;
        }
        $holder ??= User::query()->find($posting->user_id);
        if (self::isPrivilegedPosting($posting) || ($holder !== null && self::isPrivileged($holder))) {
            throw AppException::forbidden('privileged_account');
        }
    }

    /** Did an IT admin make this change? (System owners and the console are not "the IT admin".) */
    public static function byItAdmin(?User $actor): bool
    {
        return $actor !== null && in_array(Access::IT_ADMIN, SecondStep::roleNames($actor), true);
    }

    /**
     * L241.2: an IT admin's change to a content account. The holder is told in the app and, when
     * there is an email, by email; the officers' feed gets one `account.changed_by_admin` entry.
     *
     * L265.2: a seat or a delegation an IT admin prepared counts when the officer confirms it
     * (`assistant_seated`, `delegation_granted`, with `$meta {confirmed_by}`).
     *
     * @param  array{post_type: string, position: string, target: ?int}|null  $posting
     * @param  array<string, mixed>  $meta
     */
    public static function changed(?User $actor, User $account, string $change, ?array $posting = null, array $meta = [], bool $tellAccount = true): void
    {
        if (! self::byItAdmin($actor) || $actor->id === $account->id || ! self::isContent($account)) {
            return;
        }
        AuditLogger::record('account.changed_by_admin', $account->conference_id, $actor->id, 'user', $account->id, array_filter([
            'change' => $change, 'posting' => $posting, ...$meta,
        ], fn ($v) => $v !== null));
        // One notice per event: a change the holder asked for (a registration approved) is on the
        // officers' feed only; the holder has its own notice.
        if (! $tellAccount) {
            return;
        }
        $replace = ['change' => $change, 'what' => __("cuc.accounts.change.{$change}")];
        NotificationService::notify([$account], $account->conference_id, 'account_changed_by_admin', $replace, ['change' => $change]);
        if (filled($account->email)) {
            $account->notify(new SecurityNotification('account_changed_by_admin', $replace));
        }
    }

    /**
     * L283.3: does the account read report content or giving? An officer (by role or by an active
     * or coming office posting), an officer assistant, any other content role, and (D101, L347 F2)
     * a system owner, who reads reports and giving by name. An IT admin account alone does not.
     */
    public static function readsContent(User $user): bool
    {
        if (array_intersect(SecondStep::roleNames($user), [...Access::OFFICERS, ...self::CONTENT_ROLES, Access::SYSTEM_OWNER]) !== []) {
            return true;
        }

        return Posting::withoutGlobalScope('conference')->where('user_id', $user->id)->where('post_type', Posting::TYPE_UNIT)
            ->whereIn('status', ['active', 'pending'])
            ->whereIn('department_id', Department::withoutGlobalScope('conference')->where('kind', Department::KIND_OFFICE)->select('id'))
            ->exists();
    }

    /**
     * L283.3: a system owner's change to a content account, in the portal or at the console
     * (`users:privileged`). The officers' feed gets one `account.changed_by_owner` entry and the
     * other system owners are told (OwnerAlerts, never the owner who made it, never the IT admins).
     * The holder is emailed by the action itself, as before. `via` and the console's `operator`
     * come from the audit context the caller set (AuditLogger::within).
     *
     * @param  array{post_type: string, position: string, target: ?int}|null  $posting
     * @param  bool|null  $readsContent  whether the account read content before the change (an ended posting), else read now
     */
    public static function changedByOwner(?User $owner, User $account, string $change, ?array $posting = null, ?bool $readsContent = null): void
    {
        if (($owner !== null && $owner->id === $account->id) || ! in_array($change, self::OWNER_CHANGES, true)
            || ! ($readsContent ?? self::readsContent($account))) {
            return;
        }
        $via = AuditLogger::contextValue('via') === 'console' ? 'console' : 'portal';
        $operator = $via === 'console' ? mb_substr((string) AuditLogger::contextValue('operator'), 0, 120) : null;
        // L347 F2: a system owner's account has no conference; its change is listed for the officers
        // of the conference it reads (the home conference, D6).
        $conferenceId = $account->isGlobal() ? Settings::instance()->homeConferenceId() : $account->conference_id;
        AuditLogger::record('account.changed_by_owner', $conferenceId, $owner?->id, 'user', $account->id, array_filter([
            'change' => $change, 'posting' => $posting, 'via' => $via, 'operator' => $operator,
        ], fn ($v) => $v !== null && $v !== ''));
        $who = $owner !== null ? (string) $owner->name : __('cuc.mail.account_changed_by_owner.console', ['operator' => (string) $operator]);
        OwnerAlerts::send(new SystemAlertNotification('account_changed_by_owner', [
            'change' => __("cuc.mail.account_changed_by_owner.changes.{$change}"),
            'account' => (string) $account->id,
            'roles' => implode(', ', SecondStep::roleNames($account)) ?: '-',
            'who' => $who,
        ], PortalUrl::to('/accounts/'.$account->id)), null, $owner !== null ? [$owner->id] : []);
    }

    /**
     * L256.6: the IT admin's unlock and "sign out everywhere" protect an account and open nothing, so
     * they are allowed on privileged accounts too. The holder is told (in the app and by email), but
     * they are not "changes" for the officers' feed. Never for one's own account.
     */
    public static function told(User $actor, User $account, string $change): void
    {
        if ($actor->id === $account->id) {
            return;
        }
        $replace = ['change' => $change, 'what' => __("cuc.accounts.change.{$change}")];
        NotificationService::notify([$account], $account->conference_id, 'account_changed_by_admin', $replace, ['change' => $change]);
        if (filled($account->email)) {
            $account->notify(new SecurityNotification('account_changed_by_admin', $replace));
        }
    }

    /**
     * L262.5, L263.2: what the caller may do with each posting, as PostingService::end and transfer
     * decide (assertCanPost): without `accounts.privileged.manage`, nothing on an office posting or a
     * privileged holder's posting. The holders are read in full once, for their roles. Used by the
     * postings lists and by every answer that returns a posting. The holders' privilege is read
     * for the whole list at once (L265.4).
     *
     * @param  iterable<Posting>  $postings
     * @return array<int, array{end: bool, transfer: bool}>
     */
    public static function postingRights(User $actor, iterable $postings): array
    {
        $postings = collect($postings);
        $rights = self::canManagePrivileged($actor);
        $privilegedHolders = $rights ? [] : self::privilegedIds(
            User::query()->whereIn('id', $postings->pluck('user_id')->unique()->values()->all())->get(['id', 'conference_id']),
        );

        return $postings->mapWithKeys(function (Posting $p) use ($rights, $privilegedHolders) {
            $allowed = $rights || (! self::isPrivilegedPosting($p) && ! isset($privilegedHolders[$p->user_id]));

            return [$p->id => ['end' => $allowed, 'transfer' => $allowed]];
        })->all();
    }

    /** @return array{post_type: string, position: string, target: ?int} */
    public static function postingBrief(Posting $posting): array
    {
        return [
            'post_type' => (string) $posting->post_type,
            'position' => (string) $posting->position,
            'target' => match ($posting->post_type) {
                Posting::TYPE_DISTRICT => $posting->district_id,
                Posting::TYPE_CHURCH => $posting->church_id,
                Posting::TYPE_ZONE => $posting->zone_id,
                default => $posting->department_id,
            },
        ];
    }
}
