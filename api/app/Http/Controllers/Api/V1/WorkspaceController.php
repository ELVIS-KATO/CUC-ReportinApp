<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AuditedPeriod;
use App\Models\AuditFinding;
use App\Models\Church;
use App\Models\Period;
use App\Models\TreasuryWeekTotal;
use App\Services\AuditLogger;
use App\Services\GivingAccess;
use App\Services\Treasury\RollupFill;
use App\Services\Treasury\TreasuryAccess;
use App\Services\Treasury\TreasuryDocument;
use App\Services\Treasury\TreasuryRollups;
use App\Services\Treasury\Workspace;
use Brick\Math\BigDecimal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/**
 * Phase 11: the Executive Treasurer's workspace (L309, `treasury.workspace`, read-only), the
 * roll-up sums (L307) and the auditor's visit list and church views (L310.6). No giver names.
 */
class WorkspaceController extends Controller
{
    private const EXCEPTION_TYPES = ['receipts_gap', 'receipts_repeated', 'declaration_mismatch', 'slip_missing', 'late_banking', 'unusual_amount', 'not_sent', 'check_warning'];

    public function weekly(Request $request): JsonResponse
    {
        [$churches, $from, $to, $data] = $this->scope($request, ['status' => ['nullable', Rule::in(['draft', 'sent', 'final', 'returned', 'not_sent'])]]);

        return $this->page($request, Workspace::weekly($churches, $from, $to, $data['status'] ?? null));
    }

    public function ledger(Request $request): JsonResponse
    {
        [$churches, $from, $to, $data] = $this->scope($request, ['by' => ['nullable', Rule::in(['fund', 'church'])]]);
        $conferenceId = (int) $request->user()->conference_id;

        return response()->json(Workspace::ledger($churches->pluck('id')->all(), $from, $to, $data['by'] ?? 'fund', $conferenceId)
            + ['currency' => TreasuryRollups::currency($conferenceId)]);
    }

    public function trustLocal(Request $request): JsonResponse
    {
        [$churches, $from, $to] = $this->scope($request);

        return response()->json(Workspace::trustLocal($churches->pluck('id')->all(), $from, $to)
            + ['currency' => TreasuryRollups::currency((int) $request->user()->conference_id)]);
    }

    public function remittances(Request $request): JsonResponse
    {
        [$churches, $from, $to] = $this->scope($request);
        $result = Workspace::remittances($churches, $from, $to);
        $page = $this->page($request, $result['data'])->getData(true);

        return response()->json($page + ['totals' => $result['totals'], 'currency' => TreasuryRollups::currency((int) $request->user()->conference_id)]);
    }

    public function reconciliation(Request $request): JsonResponse
    {
        [$churches, $from, $to, $data] = $this->scope($request);
        abort_if(! isset($data['church']), 422, __('cuc.errors.validation_failed'));
        $church = $churches->first();
        abort_if($church === null, 404);
        $page = $this->page($request, Workspace::reconciliation($church, $from, $to))->getData(true);

        return response()->json($page + ['currency' => TreasuryRollups::currency((int) $request->user()->conference_id)]);
    }

    public function trends(Request $request): JsonResponse
    {
        [$churches, $from, $to, $data] = $this->scope($request, ['by' => ['nullable', Rule::in(['month', 'quarter'])]]);
        $conferenceId = (int) $request->user()->conference_id;
        $by = $data['by'] ?? 'month';

        return response()->json(['by' => $by, 'data' => Workspace::trends($churches->pluck('id')->all(), $from, $to, $by, $conferenceId),
            'currency' => TreasuryRollups::currency($conferenceId)]);
    }

    /** A church's statement for a month, quarter or year (L309): JSON, PDF or Excel from one model (D30). */
    public function statements(Request $request, ?string $format = null): Response
    {
        $data = $request->validate(['church' => ['required', 'integer'], 'period' => ['required', 'integer']]);
        $church = Church::query()->with('district:id,name')->findOrFail((int) $data['church']);
        $period = Period::query()->findOrFail((int) $data['period']);
        abort_unless(in_array($period->cycle, ['monthly', 'quarterly', 'annual'], true), 422, __('cuc.errors.validation_failed'));
        $statement = Workspace::statement($church, $period);
        $name = 'statement-'.$church->id.'-'.$period->id.'.'.$format;

        return match ($format) {
            'pdf' => TreasuryDocument::pdf($statement['document'], $name),
            'xlsx' => TreasuryDocument::xlsx($statement['document'], $name),
            default => response()->json($statement),
        };
    }

    public function exceptions(Request $request): JsonResponse
    {
        [$churches, $from, $to, $data] = $this->scope($request, ['type' => ['nullable', 'string', 'max:200']]);

        return $this->page($request, $this->sorted($request, Workspace::exceptions($churches, $from, $to, $this->types($data['type'] ?? null))));
    }

    public function rollups(Request $request): JsonResponse
    {
        $data = $request->validate([
            'church' => ['nullable', 'integer'], 'district' => ['nullable', 'integer'],
            'from' => ['required', 'date_format:Y-m-d'], 'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'by' => ['nullable', Rule::in(['week', 'month', 'quarter', 'year'])], 'fund' => ['nullable', 'string', 'max:40'],
        ]);
        $user = $request->user();
        $churchId = isset($data['church']) ? (int) $data['church'] : null;
        $churches = Workspace::churches(null, isset($data['district']) ? (int) $data['district'] : null, $churchId);
        if (! $user->can('treasury.workspace')) {
            $churches = $churches->filter(fn (Church $c) => TreasuryAccess::readsGiving($user, $c))->values();
        }
        abort_if($churches->isEmpty(), 403);
        $ids = $churches->pluck('id')->all();
        $conferenceId = (int) $user->conference_id;
        $funds = TreasuryRollups::funds($conferenceId);
        $fund = $data['fund'] ?? null;
        $weeks = fn (string $from, string $to) => TreasuryWeekTotal::query()->where('is_final', true)->whereIn('church_id', $ids)
            ->whereBetween('sabbath_on', [$from, $to]);
        $base = fn (string $from, string $to) => $weeks($from, $to)
            ->when($fund !== null, fn ($q) => $q->where('line', TreasuryWeekTotal::LINE_FUND)->where('fund_key', $fund));
        $out = [];
        foreach (Workspace::buckets($data['from'], $data['to'], $data['by'] ?? 'month') as [$label, $from, $to]) {
            $lines = $base($from, $to)->selectRaw('line, fund_key, kind, fund_group, currency_code, sum(amount) as amount, sum(remitted) as remitted, sum(retained) as retained')
                ->groupBy('line', 'fund_key', 'kind', 'fund_group', 'currency_code')->get();
            $order = array_flip(TreasuryRollups::order($lines->pluck('fund_key')->map(fn ($k) => (string) $k)->all(), $funds));
            $totals = $lines->sortBy(fn ($l) => [$l->line === TreasuryWeekTotal::LINE_GROUP ? 1 : 0, $order[(string) $l->fund_key] ?? 0, (string) $l->currency_code])
                ->map(fn ($l) => [
                    'line' => (string) $l->line, 'fund' => (string) $l->fund_key, 'kind' => (string) $l->kind, 'group' => $l->fund_group === null ? null : (string) $l->fund_group,
                    'label' => TreasuryRollups::label((string) $l->fund_key, $funds, (string) $l->line),
                    'amount' => (string) BigDecimal::of((string) $l->amount)->toScale(4), 'remitted' => (string) BigDecimal::of((string) $l->remitted)->toScale(4),
                    'local' => (string) BigDecimal::of((string) $l->retained)->toScale(4), 'currency' => (string) $l->currency_code,
                ])->values()->all();
            $out[] = [
                'period' => $label, 'from' => $from, 'to' => $to, 'church_id' => $churchId, 'totals' => $totals,
                // L315.6: the final weeks whatever the fund filter.
                'weeks_final' => (int) $weeks($from, $to)->distinct()->count('submission_id'),
                'weeks_expected' => RollupFill::sabbaths($from, $to) * count($ids),
            ];
        }
        $currencyTotals = $base($data['from'], $data['to'])->where('line', TreasuryWeekTotal::LINE_FUND)
            ->selectRaw('currency_code, sum(amount) as total')->groupBy('currency_code')->pluck('total', 'currency_code')
            ->map(fn ($v) => (string) BigDecimal::of((string) $v)->toScale(4))->all();

        return response()->json(['data' => $out, 'currency_totals' => (object) $currencyTotals]);
    }

    /** L310.6: the audit report of a church's month or quarter (an assigned auditor, or the workspace). */
    public function auditReport(Request $request, Church $church): Response
    {
        $user = $request->user();
        abort_unless(TreasuryAccess::isAuditorOf($user, (int) $church->id) || $user->can('treasury.workspace'), 403);
        $data = $request->validate(['period' => ['required', 'integer']]);
        $period = Period::query()->findOrFail((int) $data['period']);
        abort_unless(in_array($period->cycle, ['monthly', 'quarterly'], true), 422, __('cuc.errors.validation_failed'));
        $report = Workspace::auditReport($church, $period);
        AuditLogger::record('audit.report', $church->conference_id, $user->id, 'church', $church->id, ['period_id' => $period->id] + $report['meta']);
        // L319.8: printing corrections of giver rows is a read of that giving (D2).
        foreach ($report['giving'] as [$submission, $rows]) {
            GivingAccess::record($user, $submission, 'audit_report', $rows);
        }

        return TreasuryDocument::pdf($report['document'], 'audit-'.$church->id.'-'.$period->id.'.pdf');
    }

    /** L310.6: the auditor's churches today, most open exceptions first. */
    public function visitList(Request $request): JsonResponse
    {
        $user = $request->user();
        $ids = TreasuryAccess::auditedChurchIds($user);
        $churches = Workspace::churches($ids, null, null);
        [$from, $to] = Workspace::window((int) $user->conference_id, null, null);
        $exceptions = collect(Workspace::exceptions($churches, $from, $to, null))->countBy(fn ($e) => $e['church']['id']);
        $findings = AuditFinding::query()->whereIn('church_id', $ids)->where('status', '!=', AuditFinding::CLOSED)->get(['church_id'])->countBy('church_id');
        $rows = $churches->map(function (Church $c) use ($exceptions, $findings) {
            $last = AuditedPeriod::query()->with('period:id,label')->where('church_id', $c->id)->orderByDesc('ends_on')->first();

            return [
                'church' => ['id' => $c->id, 'name' => $c->name], 'district' => $c->district ? ['id' => $c->district->id, 'name' => $c->district->name] : null,
                'open_exceptions' => (int) ($exceptions[$c->id] ?? 0), 'open_findings' => (int) ($findings[$c->id] ?? 0),
                'last_audited' => $last ? ['period' => $last->period?->label, 'at' => $last->audited_at?->toIso8601String(), 'status' => (string) ($last->status ?? AuditedPeriod::AWAITING)] : null,
            ];
        })->sortByDesc('open_exceptions')->values();

        return response()->json(['data' => $rows]);
    }

    public function auditWeekly(Request $request, Church $church): JsonResponse
    {
        abort_unless(TreasuryAccess::isAuditorOf($request->user(), (int) $church->id), 403);
        $data = $request->validate(['from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d']]);
        [$from, $to] = Workspace::window((int) $church->conference_id, $data['from'] ?? null, $data['to'] ?? null);

        return $this->page($request, Workspace::weekly(Workspace::churches(null, null, (int) $church->id), $from, $to, null));
    }

    public function auditExceptions(Request $request, Church $church): JsonResponse
    {
        abort_unless(TreasuryAccess::isAuditorOf($request->user(), (int) $church->id), 403);
        $data = $request->validate(['from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d'], 'type' => ['nullable', 'string', 'max:200']]);
        [$from, $to] = Workspace::window((int) $church->conference_id, $data['from'] ?? null, $data['to'] ?? null);

        return $this->page($request, Workspace::exceptions(Workspace::churches(null, null, (int) $church->id), $from, $to, $this->types($data['type'] ?? null)));
    }

    /** @return array{0: Collection, 1: string, 2: string, 3: array} */
    private function scope(Request $request, array $extra = []): array
    {
        $data = $request->validate([
            'district' => ['nullable', 'integer'], 'church' => ['nullable', 'integer'],
            'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d'],
            'page' => ['nullable', 'integer', 'min:1'], 'per_page' => ['nullable', 'integer', 'min:1', 'max:200'],
            'sort' => ['nullable', Rule::in(['sabbath', 'church', 'type'])], 'dir' => ['nullable', Rule::in(['asc', 'desc'])],
            ...$extra,
        ]);
        [$from, $to] = Workspace::window((int) $request->user()->conference_id, $data['from'] ?? null, $data['to'] ?? null);

        return [Workspace::churches(null, isset($data['district']) ? (int) $data['district'] : null, isset($data['church']) ? (int) $data['church'] : null), $from, $to, $data];
    }

    private function types(?string $type): ?array
    {
        if ($type === null || $type === '') {
            return null;
        }
        $types = array_values(array_filter(array_map('trim', explode(',', $type))));
        abort_if(array_diff($types, self::EXCEPTION_TYPES) !== [], 422, __('cuc.errors.validation_failed'));

        return $types;
    }

    private function sorted(Request $request, array $rows): array
    {
        $sort = (string) $request->query('sort', 'sabbath');
        $dir = $request->query('dir', 'desc') === 'asc' ? 1 : -1;
        usort($rows, fn ($a, $b) => $dir * (match ($sort) {
            'church' => [$a['church']['name'], $a['sabbath']] <=> [$b['church']['name'], $b['sabbath']],
            'type' => [$a['type'], $a['sabbath']] <=> [$b['type'], $b['sabbath']],
            default => [$a['sabbath'], $a['church']['name']] <=> [$b['sabbath'], $b['church']['name']],
        }));

        return $rows;
    }

    private function page(Request $request, array $rows): JsonResponse
    {
        $perPage = min(200, max(1, (int) $request->query('per_page', 50)));
        $page = max(1, (int) $request->query('page', 1));

        return response()->json(['data' => array_slice($rows, ($page - 1) * $perPage, $perPage), 'meta' => ['page' => $page, 'per_page' => $perPage, 'total' => count($rows)]]);
    }
}
