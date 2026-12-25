<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\AppException;
use App\Forms\DefinitionDiff;
use App\Http\Controllers\Controller;
use App\Models\Form;
use App\Models\FormVersion;
use App\Models\FormVersionApproval;
use App\Models\User;
use App\Services\Forms\FormImpact;
use App\Services\Forms\FormPresenter;
use App\Services\Forms\FormReviewFlow;
use App\Services\Forms\HomeCards;
use App\Services\Forms\HomeStats;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * The owner's review of a form version (B4; D27, L141, L148): owner members (forms.request and a
 * current posting to the owning unit) see a version from "in review" on, approve it (bound to its
 * checksum, with the D45 choice) or ask for changes. The IT admin never approves, nor does the
 * person who submitted the version.
 */
class FormReviewController extends Controller
{
    /** The versions in review of the forms the caller's units own, oldest first. */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $units = $user->currentUnitIds();
        $forms = Form::query()->whereIn('department_id', $units)->get()
            ->filter(fn (Form $form) => Gate::forUser($user)->allows('viewReview', $form))->keyBy('id');
        $versions = FormVersion::query()->with(['submitter', 'request'])->whereIn('form_id', $forms->keys())
            ->whereNull('published_at')->where('state', FormVersion::STATE_IN_REVIEW)
            ->orderBy('submitted_at')->orderBy('id')->get();

        return response()->json(['data' => $versions->map(function (FormVersion $v) use ($forms) {
            $form = $forms[$v->form_id];
            $latest = $v->latestApproval();

            return [
                'version_id' => $v->id,
                'form' => ['key' => $form->key, 'name' => $form->name],
                'version' => $v->version,
                'state' => $v->state,
                'checksum' => $v->checksum,
                'submitted_at' => $v->submitted_at?->toIso8601String(),
                'submitted_by' => FormPresenter::user($v->submitter),
                'request' => $v->request ? ['id' => $v->request->id, 'kind' => $v->request->kind, 'title' => $v->request->title] : null,
                'approval' => $latest ? FormPresenter::approval($latest, $v) : null,
            ];
        })->values()]);
    }

    /** One version as the owner reviews it: the definition, what changed and what publishing touches. */
    public function show(Request $request, int $versionId): JsonResponse
    {
        $locale = $request->validate([
            'locale' => ['nullable', 'string', Rule::in(ConfigController::languages((int) $request->user()->conference_id)['enabled'])],
        ])['locale'] ?? 'en';
        [$form, $version] = $this->reviewable($request->user(), $versionId);
        $previous = $form->governingVersion();
        $previous = $previous && $previous->id !== $version->id ? $previous : null;
        $homeStats = FormPresenter::homeStats($form);

        return response()->json([
            'form' => FormPresenter::summary($form),
            'version' => FormPresenter::version($version),
            'definition' => $version->definition,
            'previous_definition' => $previous?->definition,
            'diff' => $previous ? DefinitionDiff::paths($previous->definition ?? [], $version->definition ?? []) : [],
            'impact' => FormImpact::of($form, $version),
            'audiences' => FormPresenter::audiences($form),
            'staged_settings' => $version->staged_settings,
            'home_stats' => $homeStats,
            // The Home as it will look: the staged statistics when the version carries some, else the live ones.
            'home_cards' => HomeCards::forForm($form, self::shownStats($version->staged_settings['home_stats'] ?? null, $homeStats), $locale),
            'request' => $version->request ? FormPresenter::request($version->request) : null,
            'approvals' => $version->approvals()->with(['decider', 'unit'])->get()->reverse()
                ->map(fn (FormVersionApproval $a) => FormPresenter::approval($a, $version))->values(),
        ]);
    }

    public function approve(Request $request, int $versionId): JsonResponse
    {
        $input = $request->validate([
            'checksum' => ['required', 'string', 'size:64'],
            'applies_to_current_period' => ['required', 'boolean'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);
        [$form, $version] = $this->decidable($request->user(), $versionId);
        $approval = FormReviewFlow::decide($form, $version, $request->user(), FormVersionApproval::APPROVED,
            (bool) $input['applies_to_current_period'], $input['note'] ?? null, $input['checksum']);

        return response()->json(['approval' => FormPresenter::approval($approval->fresh(['decider', 'unit']), $version->fresh())], 201);
    }

    public function requestChanges(Request $request, int $versionId): JsonResponse
    {
        $input = $request->validate(['note' => ['required', 'string', 'max:2000']]);
        [$form, $version] = $this->decidable($request->user(), $versionId);
        $approval = FormReviewFlow::decide($form, $version, $request->user(), FormVersionApproval::CHANGES_REQUESTED, false, $input['note']);

        return response()->json(['approval' => FormPresenter::approval($approval->fresh(['decider', 'unit']), $version->fresh())], 201);
    }

    /**
     * The statistics a Home shows, in `sort` order: the active rows of the staged list when there
     * is one, else of the live list.
     *
     * @param  list<array<string, mixed>>  $live
     * @return list<array<string, mixed>>
     */
    private static function shownStats(mixed $staged, array $live): array
    {
        $rows = is_array($staged)
            ? array_values(array_filter(array_map(fn ($row, $i) => HomeStats::normalize($row, $i), array_values($staged), array_keys(array_values($staged)))))
            : $live;
        $rows = array_values(array_filter($rows, fn (array $row) => $row['active'] === true));
        usort($rows, fn (array $a, array $b) => ((int) ($a['sort'] ?? 0)) <=> ((int) ($b['sort'] ?? 0)));

        return $rows;
    }

    /**
     * A version the caller may read as an owner member: 403 for a form their units do not own,
     * 404 for a version never submitted for review (L148: the owner does not see it being built).
     *
     * @return array{0: Form, 1: FormVersion}
     */
    private function reviewable(User $user, int $versionId): array
    {
        $version = FormVersion::query()->whereKey($versionId)->first() ?? throw AppException::notFound();
        $form = $version->form ?? throw AppException::notFound();
        if (! Gate::forUser($user)->allows('viewReview', $form)) {
            throw AppException::forbidden();
        }
        if ($version->submitted_at === null && $version->state !== FormVersion::STATE_IN_REVIEW) {
            throw AppException::notFound();
        }

        return [$form, $version];
    }

    /** @return array{0: Form, 1: FormVersion} a version the caller may decide on (L141) */
    private function decidable(User $user, int $versionId): array
    {
        $version = FormVersion::query()->whereKey($versionId)->first() ?? throw AppException::notFound();
        $form = $version->form ?? throw AppException::notFound();
        if (! Gate::forUser($user)->allows('viewReview', $form)) {
            throw AppException::forbidden();
        }
        if ($version->state !== FormVersion::STATE_IN_REVIEW || $version->published_at !== null) {
            throw AppException::conflict('not_in_review');
        }
        if (! Gate::forUser($user)->allows('approve', [$form, $version])) {
            throw AppException::forbidden();
        }

        return [$form, $version];
    }
}
