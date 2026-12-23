<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Exceptions\AppException;
use App\Http\Controllers\Controller;
use App\Models\Delegation;
use App\Models\Department;
use App\Models\District;
use App\Models\Form;
use App\Models\OfficerAssistant;
use App\Models\Posting;
use App\Models\User;
use App\Models\Zone;
use App\Services\AuditLogger;
use App\Services\Postings\PostingService;
use App\Support\Access;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * Organisation administration: departments + members, zone leadership history, officer
 * assistants (narrowed permissions JSON), and delegations with expiry.
 */
class OrgAdminController extends Controller
{
    // ---- Departments and offices (departments.manage) ----

    public function departments(Request $request): JsonResponse
    {
        $departments = Department::query()->withCount(['postings as members_count' => fn ($q) => $q->current()->where('post_type', Posting::TYPE_UNIT)])
            ->orderBy('sort')->orderBy('name')->get();

        return response()->json(['data' => $departments->map(fn (Department $d) => [
            'id' => $d->id, 'key' => $d->key, 'name' => $d->name, 'kind' => $d->kind, 'sort' => $d->sort, 'members' => $d->members_count,
        ])]);
    }

    public function storeDepartment(Request $request): JsonResponse
    {
        $input = $request->validate([
            'key' => ['required', 'string', 'max:64', 'regex:/^[a-z0-9_]+$/'],
            'name' => ['required', 'string', 'max:200'],
        ]);
        $department = Department::create($input + ['conference_id' => $request->user()->conference_id]);
        AuditLogger::record('department.create', $department->conference_id, $request->user()->id, 'department', $department->id, $input);

        return response()->json(['department' => $department->only('id', 'key', 'name')], 201);
    }

    public function updateDepartment(Request $request, Department $department): JsonResponse
    {
        $input = $request->validate(['name' => ['required', 'string', 'max:200']]);
        $department->update($input);
        AuditLogger::record('department.update', $department->conference_id, $request->user()->id, 'department', $department->id, $input);

        return response()->json(['department' => $department->only('id', 'key', 'name')]);
    }

    /** Members are the unit's current postings (D40); the old department_users rows are frozen. */
    public function departmentMembers(Request $request, Department $department): JsonResponse
    {
        $members = $department->postings()->current()->where('post_type', Posting::TYPE_UNIT)
            ->with('user:id,name,email,phone,status')->get()
            ->map(fn (Posting $p) => [
                'id' => $p->id, 'user_id' => $p->user_id, 'name' => $p->user?->name,
                'email' => $p->user?->email, 'status' => $p->user?->status, 'role' => $p->position,
                'starts_on' => $p->starts_on?->toDateString(), 'ends_on' => $p->ends_on?->toDateString(),
            ])->values();

        return response()->json(['data' => $members]);
    }

    public function addDepartmentMember(Request $request, Department $department): JsonResponse
    {
        $input = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'role' => ['nullable', 'string', 'in:director,member,holder'],
            'starts_on' => ['nullable', 'date'],
            'acknowledge_warnings' => ['nullable', 'boolean'],
        ]);
        $user = User::findOrFail($input['user_id']);
        abort_unless($user->conference_id === $request->user()->conference_id, 404);

        $exists = $department->postings()->current()->where('post_type', Posting::TYPE_UNIT)->where('user_id', $user->id)->exists();
        if (! $exists) {
            PostingService::open([
                'conference_id' => $request->user()->conference_id, 'user_id' => $user->id,
                'post_type' => Posting::TYPE_UNIT, 'department_id' => $department->id,
                'position' => $input['role'] ?? ($department->isOffice() ? 'holder' : 'director'),
                'starts_on' => $input['starts_on'] ?? null,
            ], $request->user(), $request->boolean('acknowledge_warnings', true));
        }
        AuditLogger::record('department.member_add', $department->conference_id, $request->user()->id, 'department', $department->id, ['user_id' => $user->id]);

        return response()->json(['ok' => true], 201);
    }

    public function removeDepartmentMember(Request $request, Department $department, User $user): JsonResponse
    {
        $department->postings()->current()->where('post_type', Posting::TYPE_UNIT)->where('user_id', $user->id)->get()
            ->each(fn (Posting $p) => PostingService::end($p, null, $request->user(), 'removed'));
        AuditLogger::record('department.member_remove', $department->conference_id, $request->user()->id, 'department', $department->id, ['user_id' => $user->id]);

        return response()->json(['ok' => true]);
    }

    // ---- Zone leaders (wrappers over zone postings, postings.manage) ----

    public function zoneLeaders(Request $request): JsonResponse
    {
        $leaders = Posting::query()->where('post_type', Posting::TYPE_ZONE)
            ->with(['zone:id,code,name,type', 'user:id,name,email'])->orderByDesc('starts_on')->get()
            ->map(fn (Posting $l) => [
                'id' => $l->id, 'zone' => ['id' => $l->zone_id, 'name' => $l->zone?->name, 'code' => $l->zone?->code, 'type' => $l->zone?->type],
                'user' => ['id' => $l->user_id, 'name' => $l->user?->name, 'email' => $l->user?->email],
                'starts_on' => $l->starts_on?->toDateString(), 'ends_on' => $l->ends_on?->toDateString(), 'status' => $l->status,
            ])->values();

        return response()->json(['data' => $leaders]);
    }

    /**
     * Opens a zone posting. The current leader is no longer ended silently (D31): a second holder
     * is a warning the caller acknowledges, and the old posting is ended on its own.
     */
    public function assignZoneLeader(Request $request): JsonResponse
    {
        $input = $request->validate([
            'zone_id' => ['required', 'integer', 'exists:zones,id'],
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'starts_on' => ['nullable', 'date'],
            'district_id' => ['nullable', 'integer', 'exists:districts,id'],
            'acknowledge_warnings' => ['nullable', 'boolean'],
        ]);
        $user = User::findOrFail($input['user_id']);
        abort_unless($user->conference_id === $request->user()->conference_id, 404);
        $zone = Zone::findOrFail($input['zone_id']);
        $ack = $request->boolean('acknowledge_warnings');

        $pastorInZone = $user->postings()->activePastorate()
            ->whereHas('district', fn ($d) => $d->where('zone_id', $zone->id))->exists();
        if (! $pastorInZone && ! empty($input['district_id'])) {
            $inZone = District::query()->whereKey((int) $input['district_id'])->where('zone_id', $zone->id)->exists();
            if (! $inZone) {
                throw AppException::invalid('district_not_in_zone', 'district_id');
            }
        }

        $leader = DB::transaction(function () use ($input, $user, $zone, $request, $pastorInZone, $ack) {
            if (! $pastorInZone && ! empty($input['district_id'])) {
                PostingService::open([
                    'conference_id' => $request->user()->conference_id, 'user_id' => $user->id,
                    'post_type' => Posting::TYPE_DISTRICT, 'district_id' => (int) $input['district_id'],
                    'position' => Posting::DISTRICT_PASTOR, 'starts_on' => $input['starts_on'] ?? null,
                ], $request->user(), $ack);
            }

            return PostingService::open([
                'conference_id' => $request->user()->conference_id, 'user_id' => $user->id,
                'post_type' => Posting::TYPE_ZONE, 'zone_id' => $zone->id,
                'position' => Posting::ZONE_LEADER, 'starts_on' => $input['starts_on'] ?? null,
            ], $request->user(), $ack);
        });
        AuditLogger::record('zone_leader.assign', $request->user()->conference_id, $request->user()->id, 'zone', $zone->id, ['user_id' => $user->id]);

        return response()->json(['leader' => [
            'id' => $leader->id, 'zone_id' => $leader->zone_id, 'user_id' => $leader->user_id,
            'starts_on' => $leader->starts_on?->toDateString(),
        ], 'warnings' => $leader->warnings], 201);
    }

    public function endZoneLeader(Request $request, Posting $posting): JsonResponse
    {
        abort_unless($posting->post_type === Posting::TYPE_ZONE, 404);
        $input = $request->validate(['ends_on' => ['nullable', 'date']]);
        PostingService::end($posting, $input['ends_on'] ?? null, $request->user());
        AuditLogger::record('zone_leader.end', $posting->conference_id, $request->user()->id, 'zone', $posting->zone_id, ['user_id' => $posting->user_id]);

        return response()->json(['ok' => true]);
    }

    // ---- Officer assistants ----

    public function assistants(Request $request): JsonResponse
    {
        $rows = OfficerAssistant::query()
            ->with(['assistant:id,name,email', 'officer:id,name'])
            ->orderByDesc('created_at')->get()
            ->map(fn (OfficerAssistant $a) => [
                'id' => $a->id,
                'assistant' => ['id' => $a->assistant_user_id, 'name' => $a->assistant?->name, 'email' => $a->assistant?->email],
                'officer' => ['id' => $a->officer_user_id, 'name' => $a->officer?->name],
                'permissions' => $a->permissions ?? Access::grants()[Access::OFFICER_ASSISTANT],
            ])->values();

        return response()->json(['data' => $rows]);
    }

    public function storeAssistant(Request $request): JsonResponse
    {
        $input = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'officer_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string', 'in:'.implode(',', Access::PERMISSIONS)],
        ]);
        $user = User::findOrFail($input['user_id']);
        abort_unless($user->conference_id === $request->user()->conference_id, 404);
        // The IT admin sets assistants up on an officer's behalf (D19); the officer is named.
        $officer = User::findOrFail($input['officer_user_id'] ?? $request->user()->id);
        abort_unless($officer->conference_id === $request->user()->conference_id && $officer->hasAnyRole(Access::OFFICERS), 422, 'officer_user_id must be an officer.');

        // The role grant is the ceiling — a JSON entry outside it is meaningless.
        $ceiling = Access::grants()[Access::OFFICER_ASSISTANT];
        $permissions = isset($input['permissions'])
            ? array_values(array_intersect($input['permissions'], $ceiling))
            : $ceiling;

        $row = OfficerAssistant::create([
            'conference_id' => $request->user()->conference_id,
            'assistant_user_id' => $user->id,
            'officer_user_id' => $officer->id,
            'permissions' => $permissions,
        ]);
        $this->ensureRole($user, Access::OFFICER_ASSISTANT);
        AuditLogger::record('assistant.add', $row->conference_id, $request->user()->id, 'user', $user->id, ['permissions' => $permissions]);

        return response()->json(['assistant' => ['id' => $row->id, 'user_id' => $user->id, 'permissions' => $permissions]], 201);
    }

    public function revokeAssistant(Request $request, OfficerAssistant $assistant): JsonResponse
    {
        $assistant->delete();
        AuditLogger::record('assistant.revoke', $assistant->conference_id, $request->user()->id, 'user', $assistant->assistant_user_id);

        return response()->json(['ok' => true]);
    }

    // ---- Delegations (delegations.manage) ----

    public function delegations(Request $request): JsonResponse
    {
        $rows = Delegation::query()
            ->with(['user:id,name,email', 'form:id,key,name', 'grantedBy:id,name'])
            ->orderByDesc('created_at')->get()
            ->map(fn (Delegation $d) => [
                'id' => $d->id,
                'user' => ['id' => $d->user_id, 'name' => $d->user?->name, 'email' => $d->user?->email],
                'form' => $d->form ? ['id' => $d->form->id, 'key' => $d->form->key] : null,
                'scope_type' => $d->scope_type, 'scope_id' => $d->scope_id,
                'expires_on' => $d->expires_on?->toDateString(),
                'revoked' => $d->revoked_at !== null,
                'granted_by' => $d->grantedBy?->name,
                'live' => $d->revoked_at === null && ($d->expires_on === null || $d->expires_on->gte(now())),
            ])->values();

        return response()->json(['data' => $rows]);
    }

    public function storeDelegation(Request $request): JsonResponse
    {
        $input = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'form_key' => ['nullable', 'string', 'exists:forms,key'],
            'scope_type' => ['required', 'string', 'in:zone,district,conference'],
            'scope_id' => ['nullable', 'integer'],
            'expires_on' => ['nullable', 'date', 'after:today'],
        ]);
        $user = User::findOrFail($input['user_id']);
        abort_unless($user->conference_id === $request->user()->conference_id, 404);

        $delegation = Delegation::create([
            'conference_id' => $request->user()->conference_id,
            'user_id' => $user->id,
            'form_id' => isset($input['form_key']) ? Form::where('key', $input['form_key'])->value('id') : null,
            'scope_type' => $input['scope_type'],
            'scope_id' => $input['scope_id'] ?? null,
            'expires_on' => $input['expires_on'] ?? null,
            'granted_by' => $request->user()->id,
        ]);
        $this->ensureRole($user, Access::DELEGATED_USER);
        AuditLogger::record('delegation.create', $delegation->conference_id, $request->user()->id, 'user', $user->id, [
            'form' => $input['form_key'] ?? 'all', 'scope' => $input['scope_type'].':'.($input['scope_id'] ?? 'all'),
            'expires_on' => $delegation->expires_on?->toDateString(),
        ]);

        return response()->json(['delegation' => ['id' => $delegation->id, 'user_id' => $user->id, 'expires_on' => $delegation->expires_on?->toDateString()]], 201);
    }

    public function revokeDelegation(Request $request, Delegation $delegation): JsonResponse
    {
        $delegation->update(['revoked_at' => now()]);
        AuditLogger::record('delegation.revoke', $delegation->conference_id, $request->user()->id, 'user', $delegation->user_id);

        return response()->json(['ok' => true]);
    }

    private function ensureRole(User $user, string $role): void
    {
        $registrar = app(PermissionRegistrar::class);
        $previous = $registrar->getPermissionsTeamId();
        $registrar->setPermissionsTeamId($user->conference_id ?? 0);
        try {
            if (! $user->hasRole($role)) {
                $user->assignRole($role);
            }
        } finally {
            $registrar->setPermissionsTeamId($previous);
        }
    }
}
