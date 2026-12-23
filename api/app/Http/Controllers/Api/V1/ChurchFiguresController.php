<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Church;
use App\Models\District;
use App\Models\Form;
use App\Models\Metric;
use App\Models\Period;
use App\Models\Submission;
use App\Models\User;
use App\Services\RecipientResolver;
use App\Services\ReportScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Per-church headline figures of one district for one period — the table inside an
 * expanded district of the grouped Reports view. Read from metrics (never answers JSON),
 * the same flattened figures the dashboards quote.
 */
class ChurchFiguresController extends Controller
{
    private const STATS_FORM = 'secretary_stats_q';

    private const TITHE_FORM = 'church_tithe_q';

    /** Output column => [form key, metric field_key]. */
    private const FIGURES = [
        'members' => [self::STATS_FORM, 'stats.6'],
        'baptisms' => [self::STATS_FORM, 'stats.4a'],
        'seventh_sabbath' => [self::STATS_FORM, 'stats.16b'],
        'tithe_received' => [self::TITHE_FORM, 'tithe.total_received'],
        'tithe_remitted' => [self::TITHE_FORM, 'tithe.total_remitted'],
    ];

    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'district_id' => ['required', 'integer'],
            'period_id' => ['required', 'integer'],
        ]);
        $district = District::query()->findOrFail((int) $request->query('district_id'));
        $period = Period::query()->findOrFail((int) $request->query('period_id'));
        $forms = Form::query()->whereIn('key', [self::STATS_FORM, self::TITHE_FORM])->pluck('id', 'key');

        abort_unless($this->mayView($request->user(), $district, $period, $forms->get(self::STATS_FORM)), 403,
            'This district is outside your scope.');

        $churches = Church::query()
            ->where('district_id', $district->id)
            ->where('active', true)
            ->orderBy('sort')->orderBy('name')
            ->get(['id', 'name', 'type']);

        $fieldToColumn = [];
        foreach (self::FIGURES as $column => [$formKey, $fieldKey]) {
            $fieldToColumn[($forms[$formKey] ?? 0).'|'.$fieldKey] = $column;
        }

        // Only submitted reports count — the same rule as the dashboard's submission status.
        $values = $forms->isEmpty() ? collect() : Metric::query()
            ->whereIn('form_id', $forms->values())
            ->where('period_id', $period->id)
            ->where('district_id', $district->id)
            ->whereNotNull('church_id')
            ->where('row_key', '!=', '_totals')
            ->whereIn('field_key', array_column(self::FIGURES, 1))
            ->whereIn('submission_id', Submission::query()->where('status', 'submitted')->select('id'))
            ->get(['form_id', 'field_key', 'church_id', 'value_num']);

        $byChurch = [];
        foreach ($values as $metric) {
            $column = $fieldToColumn[$metric->form_id.'|'.$metric->field_key] ?? null;
            if ($column !== null) {
                $byChurch[$metric->church_id][$column] = ($byChurch[$metric->church_id][$column] ?? 0) + (float) $metric->value_num;
            }
        }

        $totals = array_fill_keys(array_keys(self::FIGURES), 0);
        $rows = $churches->map(function (Church $church) use ($byChurch, &$totals) {
            $row = ['church_id' => $church->id, 'name' => $church->name, 'type' => $church->type];
            foreach (array_keys(self::FIGURES) as $column) {
                $value = self::number($byChurch[$church->id][$column] ?? 0);
                $row[$column] = $value;
                $totals[$column] += $value;
            }

            return $row;
        })->values();

        return response()->json(['data' => $rows, 'totals' => array_map(self::number(...), $totals)]);
    }

    /**
     * With a stats report on file the report's own view rule decides. Without one (the
     * district is missing) anyone who would see that report once filed may look.
     */
    private function mayView(User $user, District $district, Period $period, ?int $statsFormId): bool
    {
        ReportScope::submissionsQuery($user); // aborts for the platform owner outside a support window
        $stats = $statsFormId ? Submission::query()
            ->where('form_id', $statsFormId)
            ->where('period_id', $period->id)
            ->where('district_id', $district->id)
            ->first() : null;
        if ($stats) {
            return ReportScope::canView($user, $stats);
        }

        return $user->hasPermissionTo('reports.view.all')
            || ($statsFormId && $user->hasPermissionTo('reports.view.seen_by')
                && RecipientResolver::viewerUnitIds(Form::query()->findOrFail($statsFormId))
                    ->intersect($user->currentUnitIds())->isNotEmpty())
            || ($user->hasPermissionTo('reports.view.zone')
                && $user->currentZoneIds()->contains((int) $district->zone_id))
            || $user->currentDistrictIds()->contains((int) $district->id);
    }

    /** Whole numbers as ints so the JSON reads 412, not 412.0; money keeps its cents if any. */
    private static function number(float|int $value): float|int
    {
        return floor($value) == $value ? (int) $value : round($value, 4);
    }
}
