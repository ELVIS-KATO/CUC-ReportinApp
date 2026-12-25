<?php

use App\Models\Form;
use App\Models\FormVersion;
use App\Models\User;
use App\Support\CurrentConference;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\PermissionRegistrar;

/**
 * Phase 5, B1 (L141, L148, L155, D19, D27): the IT admin builds and never approves; an owner
 * member (forms.request and a current posting to the owning unit) approves, but never a version
 * they submitted themselves.
 */
function p5polForm(string $key): Form
{
    return Form::withoutGlobalScope('conference')->where('key', $key)->firstOrFail();
}

function p5polAllows(User $user, string $ability, array $arguments): bool
{
    $registrar = app(PermissionRegistrar::class);
    $registrar->setPermissionsTeamId($user->conference_id);
    try {
        return app(CurrentConference::class)->within($user->conference_id, fn () => Gate::forUser($user)->allows($ability, $arguments));
    } finally {
        $registrar->setPermissionsTeamId(null);
    }
}

function p5polVersion(Form $form, ?int $submittedBy = null): FormVersion
{
    return app(CurrentConference::class)->within($form->conference_id, fn () => FormVersion::query()->create([
        'form_id' => $form->id, 'version' => (int) FormVersion::query()->where('form_id', $form->id)->withTrashed()->max('version') + 1, 'definition' => $form->currentVersion->definition,
        'checksum' => $form->currentVersion->checksum, 'published_at' => null,
        'state' => FormVersion::STATE_IN_REVIEW, 'submitted_by' => $submittedBy,
    ]));
}

test('only forms.design holders design, and the IT admin never approves', function () {
    $admin = $this->makeUser('it_admin');
    $form = p5polForm('womens_ministries_q');
    $version = p5polVersion($form, $admin->id);

    expect(p5polAllows($admin, 'design', [Form::class]))->toBeTrue()
        ->and(p5polAllows($admin, 'approve', [$form, $version]))->toBeFalse()
        ->and(p5polAllows($admin, 'viewReview', [$form]))->toBeFalse();
    foreach (['executive_secretary', 'departmental_director', 'district_pastor', 'church_treasurer'] as $role) {
        expect(p5polAllows($this->makeUser($role), 'design', [Form::class]))->toBeFalse();
    }
});

test('a director of the owning department approves; another department\'s director does not', function () {
    $form = p5polForm('womens_ministries_q'); // owned by women_children
    $owner = $this->makeUser('departmental_director');
    $this->postToUnit($owner, 'women_children');
    $other = $this->makeUser('departmental_director');
    $this->postToUnit($other, 'youth_chaplaincy_music');
    $version = p5polVersion($form, $this->makeUser('it_admin')->id);

    expect(p5polAllows($owner, 'approve', [$form, $version]))->toBeTrue()
        ->and(p5polAllows($owner, 'viewReview', [$form]))->toBeTrue()
        ->and(p5polAllows($owner, 'request', [$form]))->toBeTrue()
        ->and(p5polAllows($other, 'approve', [$form, $version]))->toBeFalse()
        ->and(p5polAllows($other, 'request', [$form]))->toBeFalse();
});

test('the officer of the owning office approves; another office\'s officer does not (L157)', function () {
    $form = p5polForm('church_monthly'); // the President's office
    $version = p5polVersion($form, $this->makeUser('it_admin')->id);

    expect(p5polAllows($this->makeUser('president'), 'approve', [$form, $version]))->toBeTrue()
        ->and(p5polAllows($this->makeUser('executive_secretary'), 'approve', [$form, $version]))->toBeFalse()
        ->and(p5polAllows($this->makeUser('executive_secretary'), 'approve', [p5polForm('secretary_stats_q'), p5polVersion(p5polForm('secretary_stats_q'))]))->toBeTrue();
});

test('nobody approves a version they submitted, and a member without forms.request never approves', function () {
    $form = p5polForm('womens_ministries_q');
    $owner = $this->makeUser('departmental_director');
    $this->postToUnit($owner, 'women_children');
    $member = $this->makeUser('district_pastor', $this->district('Makerere'));
    $this->postToUnit($member, 'women_children', 'member');

    expect(p5polAllows($owner, 'approve', [$form, p5polVersion($form, $owner->id)]))->toBeFalse()
        ->and(p5polAllows($member, 'approve', [$form, p5polVersion($form)]))->toBeFalse()
        ->and(p5polAllows($member, 'viewReview', [$form]))->toBeFalse();
});

test('a version of another form is never approved through this form', function () {
    $owner = $this->makeUser('departmental_director');
    $this->postToUnit($owner, 'women_children');

    expect(p5polAllows($owner, 'approve', [p5polForm('womens_ministries_q'), p5polVersion(p5polForm('youth_q'))]))->toBeFalse();
});
