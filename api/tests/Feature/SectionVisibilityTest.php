<?php

use App\Models\Department;
use App\Models\Form;
use App\Models\Period;
use App\Models\Submission;
use App\Services\Export\PaperData;
use App\Services\SectionVisibility;
use App\Support\CurrentConference;
use Illuminate\Support\Facades\Auth;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

/**
 * Spec §10: departmentals see only the district_monthly sections their department is named in;
 * officers/admin and the filler see everything.
 */
beforeEach(function () {
    $this->district = $this->district('Bunga Central');
    $this->pastor = $this->makeUser('district_pastor', $this->district);
    $this->form = Form::withoutGlobalScope('conference')->where('key', 'district_monthly')->firstOrFail();
    $this->period = Period::withoutGlobalScope('conference')->where('cycle', 'monthly')->where('starts_on', '<=', now())->orderByDesc('starts_on')->firstOrFail();

    // Draft a real submission via the API so it exists in scope.
    postJson("/api/v1/forms/district_monthly/periods/{$this->period->id}/draft", [], $this->tokenHeaders($this->pastor))->assertOk();
    $this->submission = Submission::where('district_id', $this->district->id)->where('form_id', $this->form->id)->firstOrFail();
    Auth::forgetGuards();
});

function sectionKeys(array $payload): array
{
    return array_column($payload['submission']['definition']['sections'] ?? [], 'key');
}

it('shows fillers and officers every section but narrows a departmental viewer', function () {
    // Filler sees everything.
    $all = sectionKeys(getJson("/api/v1/submissions/{$this->submission->id}", $this->tokenHeaders($this->pastor))->json());
    expect(count($all))->toBeGreaterThan(10);

    // Departmental member of ministerial_family sees only sections named for it (+ everyone).
    Auth::forgetGuards();
    $dept = $this->makeUser('departmental_director');
    $this->postToUnit($dept, 'ministerial_family');
    Auth::forgetGuards();
    $payload = getJson("/api/v1/submissions/{$this->submission->id}", $this->tokenHeaders($dept))->assertOk()->json();
    $keys = sectionKeys($payload);
    // Sections routed to ministerial_family in database/data/form_routing.json (D74).
    // The sign-off section (D3) goes with whatever the viewer sees.
    expect($keys)->toBe(['a', 'b', 'd', 'f', 'h', 'j', 'k', 'l', 'm', 'n', 'n_sign_off']);
    expect(array_keys($payload['submission']['answers']))->each->toBeIn($keys);

    // Officer sees everything.
    Auth::forgetGuards();
    $officer = $this->makeUser('president');
    $full = sectionKeys(getJson("/api/v1/submissions/{$this->submission->id}", $this->tokenHeaders($officer))->json());
    expect($full)->toBe($all);
});

it('filters the preview payload for departmental viewers', function () {
    $dept = $this->makeUser('departmental_director');
    $this->postToUnit($dept, 'personal_ministry_amr_men');
    Auth::forgetGuards();
    $payload = postJson("/api/v1/submissions/{$this->submission->id}/preview", [], $this->tokenHeaders($dept))->assertOk()->json();
    expect(array_keys($payload['answers']))->each->toBeIn(['a', 'c', 'f']);
});

it('limits the PDF export to the viewer sections', function () {
    $dept = $this->makeUser('departmental_director');
    $this->postToUnit($dept, 'education_parl');
    Auth::forgetGuards();
    $res = $this->get("/api/v1/submissions/{$this->submission->id}/pdf", $this->tokenHeaders($dept))->assertOk();
    $pdf = $res->getContent();
    expect($pdf)->toContain('%PDF')
        ->and($pdf)->not->toContain('DECLARATION AND APPROVAL'); // section N is not routed to education_parl

    // A department that is not a recipient of the form cannot open it at all (D64).
    $other = $this->makeUser('departmental_director');
    $this->postToUnit($other, 'health_ministries');
    Auth::forgetGuards();
    $this->get("/api/v1/submissions/{$this->submission->id}/pdf", $this->tokenHeaders($other))->assertForbidden();
});

it('adds the sign-off section to any routed part of the report, never on its own, and the paper model skips it', function () {
    $within = fn (callable $fn) => app(CurrentConference::class)->within($this->cuc()->id, $fn);
    $submission = $within(fn () => Submission::query()->with(['form', 'formVersion', 'period', 'district', 'zone', 'conference'])->findOrFail($this->submission->id));
    $definition = $submission->formVersion->definition;
    expect(collect($definition['sections'])->firstWhere('key', 'n_sign_off')['layout'] ?? null)->toBe('sign_off');

    $dept = $this->makeUser('departmental_director');
    $this->postToUnit($dept, 'education_parl');
    [$cut, $answers] = $within(fn () => SectionVisibility::filter($definition, ['a' => [], 'g' => [], 'n' => ['n_leader_name' => 'X']], $dept, $submission));
    expect(array_column($cut['sections'], 'key'))->toBe(['a', 'g', 'n_sign_off'])
        ->and(array_keys($answers))->toBe(['a', 'g']);

    // A viewer routed to nothing of the form sees no section, the sign-off included.
    $none = $this->makeUser('departmental_director');
    $this->postToUnit($none, 'health_ministries');
    [$nothing] = $within(fn () => SectionVisibility::filter($definition, [], $none, $submission));
    expect(array_column($nothing['sections'], 'key'))->not->toContain('n_sign_off');

    // The paper model draws the sign-off where the paper has its signature lines (D3, L109).
    $model = $within(fn () => PaperData::build($submission, $this->makeUser('president')));
    $signOff = collect($model['blocks'])->firstWhere('kind', 'sign_off');
    expect($signOff['section'])->toBe('n_sign_off')
        ->and($signOff['entries'][0]['role'])->toBe('submitter')
        ->and($signOff['entries'][0]['label'])->toBe('DISTRICT LEADER (PASTOR)');
});
