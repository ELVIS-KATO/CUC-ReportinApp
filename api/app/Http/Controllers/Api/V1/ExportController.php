<?php

namespace App\Http\Controllers\Api\V1;

use App\Exports\SubmissionsListExport;
use App\Exports\SubmissionXlsxExport;
use App\Http\Controllers\Controller;
use App\Models\Form;
use App\Models\Period;
use App\Models\Submission;
use App\Models\Zone;
use App\Services\Export\AssembledWomens;
use App\Services\Export\PaperData;
use App\Services\RecipientResolver;
use App\Services\ReportScope;
use App\Support\Settings\Settings;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Concerns\FromView;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** PDF/Excel exports — perm reports.export plus the same visibility scope as viewing. */
class ExportController extends Controller
{
    public function pdf(Request $request, Submission $submission)
    {
        Gate::forUser($request->user())->authorize('reports.export');
        abort_unless(ReportScope::canView($request->user(), $submission), 403);

        $data = PaperData::build($submission->loadMissing(['form', 'formVersion', 'period', 'district', 'zone', 'submitter', 'conference']), $request->user(), $this->locale($request));

        return Pdf::loadView('reports.submission', $data)
            ->setPaper('a4', $data['orientation'])
            ->download(($submission->reference_no ?? 'draft').'.pdf');
    }

    public function xlsx(Request $request, Submission $submission): BinaryFileResponse
    {
        Gate::forUser($request->user())->authorize('reports.export');
        abort_unless(ReportScope::canView($request->user(), $submission), 403);

        return Excel::download(
            new SubmissionXlsxExport($submission, $request->user(), $this->locale($request)),
            ($submission->reference_no ?? 'draft').'.xlsx',
        );
    }

    /** Same filters as GET submissions, streamed in chunks. */
    public function listXlsx(Request $request): BinaryFileResponse
    {
        Gate::forUser($request->user())->authorize('reports.export');
        $request->validate([
            'form' => ['nullable', 'string'],
            'period' => ['nullable', 'integer'],
            'year' => ['nullable', 'integer'],
            'zone' => ['nullable', 'integer'],
            'district' => ['nullable', 'integer'],
            'status' => ['nullable', 'string'],
            'late' => ['nullable'],
        ]);

        $query = ReportScope::filteredSubmissionsQuery(
            $request->user(),
            $request->only(['form', 'period', 'year', 'zone', 'district', 'status', 'late']),
        );

        return Excel::download(new SubmissionsListExport($query), 'submissions-export.xlsx');
    }

    /** Department-assembled print/export of a zone form listed in exports.assembled_forms (spec 10.6, D81). */
    public function assembled(Request $request, Form $form, Period $period, string $format)
    {
        $user = $request->user();
        Gate::forUser($user)->authorize('reports.export');
        abort_unless(in_array($form->key, (array) Settings::instance()->get('exports.assembled_forms'), true), 404);
        // D27: the same Seen-by narrowing as GET /submissions — officers, or a unit that owns,
        // receives or is ticked to see the form.
        abort_unless($user->hasPermissionTo('reports.view.all')
            || ($user->hasPermissionTo('reports.view.seen_by')
                && RecipientResolver::viewerUnitIds($form)->intersect($user->currentUnitIds())->isNotEmpty()), 403);

        // ?zone=: the zone summary (D36): the zone's districts, one row each, once the form is
        // filled per district; a zone-level quarter shows that zone's own row.
        $zoneId = $request->validate(['zone' => ['nullable', 'integer']])['zone'] ?? null;
        $zone = $zoneId === null ? null : Zone::query()->findOrFail((int) $zoneId);
        $data = AssembledWomens::build($form, $period, $this->locale($request), $zone);
        $name = $form->key.'-'.$period->label.($zone ? '-'.$zone->code : '');

        if ($format === 'pdf') {
            return Pdf::loadView('reports.submission', $data)
                ->setPaper('a4', 'landscape')
                ->download($name.'.pdf');
        }

        return Excel::download(
            new class($data) implements FromView
            {
                public function __construct(private array $data) {}

                public function view(): View
                {
                    return view('reports.submission-xlsx', $this->data);
                }
            },
            $name.'.xlsx',
        );
    }

    /** The print language (?locale=, an enabled language; default English, like the paper originals). */
    private function locale(Request $request): string
    {
        $enabled = ConfigController::languages((int) $request->user()->conference_id)['enabled'];
        $input = $request->validate(['locale' => ['nullable', 'string', Rule::in($enabled)]]);

        return $input['locale'] ?? 'en';
    }
}
