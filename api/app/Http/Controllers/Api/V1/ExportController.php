<?php

namespace App\Http\Controllers\Api\V1;

use App\Exports\SubmissionsListExport;
use App\Exports\SubmissionXlsxExport;
use App\Http\Controllers\Controller;
use App\Models\Form;
use App\Models\Period;
use App\Models\Submission;
use App\Services\Export\AssembledWomens;
use App\Services\Export\PaperData;
use App\Services\ReportScope;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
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

        $data = PaperData::build($submission->loadMissing(['form', 'formVersion', 'period', 'district', 'zone', 'submitter', 'conference']), $request->user());

        return Pdf::loadView('reports.submission', $data)
            ->setPaper('a4', $data['orientation'])
            ->download(($submission->reference_no ?? 'draft').'.pdf');
    }

    public function xlsx(Request $request, Submission $submission): BinaryFileResponse
    {
        Gate::forUser($request->user())->authorize('reports.export');
        abort_unless(ReportScope::canView($request->user(), $submission), 403);

        return Excel::download(
            new SubmissionXlsxExport($submission, $request->user()),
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

    /** Department-assembled womens_ministries_q print/export (spec 10.6). */
    public function assembledWomens(Request $request, Period $period, string $format)
    {
        Gate::forUser($request->user())->authorize('reports.export');
        abort_unless($request->user()->hasPermissionTo('reports.view.all') || $request->user()->hasPermissionTo('reports.view.seen_by'), 403);

        $form = Form::query()->where('key', 'womens_ministries_q')->firstOrFail();
        $data = AssembledWomens::build($form, $period);

        if ($format === 'pdf') {
            return Pdf::loadView('reports.submission', $data)
                ->setPaper('a4', 'landscape')
                ->download('womens_ministries_q-'.$period->label.'.pdf');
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
            'womens_ministries_q-'.$period->label.'.xlsx',
        );
    }
}
