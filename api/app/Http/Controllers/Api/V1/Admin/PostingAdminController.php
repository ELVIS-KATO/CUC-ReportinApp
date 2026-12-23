<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Posting;
use App\Models\User;
use App\Services\Postings\PostingRules;
use App\Services\Postings\PostingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** D31, D40: every post (district, church, zone, unit) is a posting with dates (postings.manage). */
class PostingAdminController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $input = $request->validate([
            'user_id' => ['nullable', 'integer'],
            'post_type' => ['nullable', Rule::in(array_keys(Posting::POSITIONS))],
            'current' => ['nullable', 'boolean'],
        ]);
        $rows = Posting::query()->with(['user:id,name,email', 'district:id,name', 'church:id,name', 'zone:id,name', 'unit:id,key,name,kind'])
            ->when($input['user_id'] ?? null, fn ($q, $id) => $q->where('user_id', $id))
            ->when($input['post_type'] ?? null, fn ($q, $type) => $q->where('post_type', $type))
            ->when($request->boolean('current'), fn ($q) => $q->current())
            ->orderByDesc('starts_on')->limit(500)->get();

        return response()->json(['data' => $rows->map(fn (Posting $p) => self::present($p))->values()]);
    }

    public function store(Request $request): JsonResponse
    {
        $input = $request->validate([
            'user_id' => ['required', 'integer', Rule::exists('users', 'id')->where('conference_id', $request->user()->conference_id)],
            'post_type' => ['required', Rule::in(array_keys(Posting::POSITIONS))],
            'position' => ['required', 'string', 'max:40'],
            'district_id' => ['nullable', 'integer', Rule::exists('districts', 'id')->where('conference_id', $request->user()->conference_id)],
            'church_id' => ['nullable', 'integer', Rule::exists('churches', 'id')->where('conference_id', $request->user()->conference_id)],
            'zone_id' => ['nullable', 'integer', Rule::exists('zones', 'id')->where('conference_id', $request->user()->conference_id)],
            'department_id' => ['nullable', 'integer', Rule::exists('departments', 'id')->where('conference_id', $request->user()->conference_id)],
            'starts_on' => ['nullable', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'acknowledge_warnings' => ['nullable', 'boolean'],
        ]);
        $posting = PostingService::open($input, $request->user(), $request->boolean('acknowledge_warnings'));

        return response()->json(['posting' => self::present($posting->load(['user', 'district', 'church', 'zone', 'unit'])), 'warnings' => $posting->warnings], 201);
    }

    public function end(Request $request, Posting $posting): JsonResponse
    {
        $input = $request->validate(['ends_on' => ['nullable', 'date'], 'reason' => ['nullable', 'string', 'max:200']]);
        $posting = PostingService::end($posting, $input['ends_on'] ?? null, $request->user(), $input['reason'] ?? null);

        return response()->json([
            'posting' => self::present($posting->load(['user', 'district', 'church', 'zone', 'unit'])),
            'warnings' => $posting->warnings,
        ]);
    }

    public function transfer(Request $request): JsonResponse
    {
        $input = $request->validate([
            'posting_id' => ['required', 'integer'],
            'ends_on' => ['required', 'date'],
            'to_user_id' => ['required', 'integer', Rule::exists('users', 'id')->where('conference_id', $request->user()->conference_id)],
            'starts_on' => ['required', 'date'],
            'position' => ['nullable', 'string', 'max:40'],
            'church_id' => ['nullable', 'integer', Rule::exists('churches', 'id')->where('conference_id', $request->user()->conference_id)],
            'acknowledge_warnings' => ['nullable', 'boolean'],
        ]);
        $from = Posting::query()->findOrFail($input['posting_id']);
        $to = PostingService::transfer($from, $input, $request->user(), $request->boolean('acknowledge_warnings'));

        return response()->json(['posting' => self::present($to->load(['user', 'district', 'church', 'zone', 'unit'])), 'warnings' => $to->warnings], 201);
    }

    public function toFix(): JsonResponse
    {
        return response()->json(['data' => PostingRules::toFix()]);
    }

    /** @return array<string, mixed> */
    public static function present(Posting $p): array
    {
        return [
            'id' => $p->id,
            'user' => $p->user instanceof User ? ['id' => $p->user->id, 'name' => $p->user->name] : null,
            'post_type' => $p->post_type,
            'position' => $p->position,
            'district' => $p->district ? ['id' => $p->district->id, 'name' => $p->district->name] : null,
            'church' => $p->church ? ['id' => $p->church->id, 'name' => $p->church->name] : null,
            'zone' => $p->zone ? ['id' => $p->zone->id, 'name' => $p->zone->name] : null,
            'unit' => $p->unit ? ['id' => $p->unit->id, 'key' => $p->unit->key, 'name' => $p->unit->name, 'kind' => $p->unit->kind] : null,
            'status' => $p->status,
            'starts_on' => $p->starts_on?->toDateString(),
            'ends_on' => $p->ends_on?->toDateString(),
            'handover_from_id' => $p->handover_from_id,
            'end_reason' => $p->end_reason,
        ];
    }
}
