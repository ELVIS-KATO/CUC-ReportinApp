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
use App\Services\Structure\StructureTimeline;
use App\Support\Settings\FigureSources;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Per-church headline figures of one district for one period — the table inside an
 * expanded district of the grouped Reports view. Read from metrics (never answers JSON),
 * the same flattened figures the dashboards quote.
 */
class ChurchFiguresController extends Controller
{
    /** Output column => dashboard figure (its form and field are the `dashboard.figures` setting, D81). */
    private const FIGURES = [
        'members' => 'membership',
        'baptisms' => 'baptisms',
        'seventh_sabbath' => 'seventh_sabbath',
        'tithe_received' => 'tithe_received',
        'tithe_remitted' => 'tithe_remitted',
    ];

    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'district_id' => ['required', 'integer'],
            'period_id' => ['required', 'integer'],
        ]);
        $district = District::query()->findOrFail((int) $request->query('district_id'));
        $period = Period::query()->findOrFail((int) $request->query('period_id'));
        $sources = collect(self::FIGURES)->map(fn ($figure) => [FigureSources::form($figure), FigureSources::field($figure)])
            ->filter(fn ($source) => $source[0] !== null && $source[1] !== null);
        $statsFormKey = FigureSources::form('statistics_report');
        $forms = Form::query()->whereIn('key', $sources->pluck(0)->push($statsFormKey)->filter()->unique()->values())->pluck('id', 'key');

        abort_unless($this->mayView($request->user(), $district, $period, $statsFormKey ? $forms->get($statsFormKey) : null), 403,
            'This district is outside your scope.');

        // The churches listed in the district on the period's start (L17).
        $churches = Church::query()
            ->whereIn('id', StructureTimeline::churchIds($district->id, $period->starts_on->toDateString()))
            ->orderBy('sort')->orderBy('name')
            ->get(['id', 'name', 'type']);

        $fieldToColumn = [];
        foreach ($sources as $column => [$formKey, $fieldKey]) {
            $fieldToColumn[($forms[$formKey] ?? 0).'|'.$fieldKey][] = $column;
        }

        // Only submitted reports count — the same rule as the dashboard's submission status.
        $values = $sources->isEmpty() ? collect() : Metric::query()
            ->whereIn('form_id', $sources->map(fn ($source) => $forms[$source[0]] ?? 0)->unique()->values())
            ->where('period_id', $period->id)
            ->where('district_id', $district->id)
            ->whereNotNull('church_id')
            ->where('row_key', '!=', '_totals')
            ->whereIn('field_key', $sources->pluck(1)->unique()->values())
            ->whereIn('submission_id', Submission::query()->where('status', 'submitted')->select('id'))
            ->get(['form_id', 'field_key', 'church_id', 'value_num']);

        $byChurch = [];
        foreach ($values as $metric) {
            foreach ($fieldToColumn[$metric->form_id.'|'.$metric->field_key] ?? [] as $column) {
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
