<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Posting;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** D19: a read-only staff list (names, roles, current postings and contacts) for officers and the IT admin. */
class StaffController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $input = $request->validate(['search' => ['nullable', 'string', 'max:100']]);
        $search = $input['search'] ?? null;

        // Users have no tenant global scope: the list is the caller's own conference only.
        $term = $search === null ? null : '%'.str_replace(['%', '_'], '', $search).'%';
        $users = User::query()->where('conference_id', $request->user()->conference_id)->where('status', 'approved')
            ->when($term, fn ($q) => $q->where(fn ($q) => $q->where('name', 'like', $term)
                ->orWhere('email', 'like', $term)->orWhere('phone', 'like', $term)))
            ->with(['roles', 'postings' => fn ($q) => $q->current()->with(['district', 'church', 'zone', 'unit'])])
            ->orderBy('name')->limit(500)->get();

        return response()->json(['data' => $users->map(fn (User $u) => [
            'id' => $u->id,
            'name' => $u->name,
            'roles' => $u->roles->pluck('name')->values(),
            'postings' => $u->postings->map(fn (Posting $p) => [
                'post_type' => $p->post_type,
                'position' => $p->position,
                'target' => $p->church?->name ?? $p->district?->name ?? $p->zone?->name ?? $p->unit?->name,
            ])->values(),
            'phone' => $u->phone,
            'email' => $u->email,
        ])->values()]);
    }
}
