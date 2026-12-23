<?php

use App\Models\Department;
use App\Models\Form;
use App\Models\Period;
use App\Models\Submission;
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
    expect($keys)->toBe(['a', 'b', 'd', 'f', 'h', 'j', 'k', 'l', 'm', 'n']);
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
