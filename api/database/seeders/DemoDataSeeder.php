<?php

namespace Database\Seeders;

use App\Models\Announcement;
use App\Models\Church;
use App\Models\Conference;
use App\Models\Department;
use App\Models\District;
use App\Models\Form;
use App\Models\Period;
use App\Models\Posting;
use App\Models\Submission;
use App\Models\User;
use App\Models\Zone;
use App\Services\RegistrationService;
use App\Services\Structure\StructureTimeline;
use App\Services\SubmissionService;
use App\Support\Access;
use App\Support\CurrentConference;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * Buyer-presentation dataset: realistic accounts for every role and reports in
 * every lifecycle state, generated through the system's own draft/save/submit
 * machinery so carry-forward, calculated totals, metrics and notifications are
 * exactly what real usage produces. NOT idempotent — run once against a fresh
 * database (after DatabaseSeeder + ChurchRegisterSeeder).
 *
 * Every account shares one password: demo123
 */
class DemoDataSeeder extends Seeder
{
    public const PASSWORD = 'demo123';

    private const FIRST = ['Mukasa', 'Nakimuli', 'Ssemwanga', 'Nansubuga', 'Kigozi', 'Namono', 'Okello', 'Mugerwa', 'Kiwanuka', 'Nalwoga', 'Namayanja', 'Sserunkuma', 'Kavuma', 'Luwaga', 'Nsubuga', 'Mubiru', 'Ssempala', 'Kasirye', 'Mugisha', 'Tumusiime', 'Byaruhanga', 'Atuhaire', 'Nabunya', 'Ssekandi', 'Babirye', 'Wasswa', 'Kato', 'Nakato', 'Lubega', 'Namugerwa', 'Ssenyonga', 'Kizza', 'Nabukeera', 'Mawanda', 'Nakiganda', 'Sserwadda', 'Kizito', 'Nampiima', 'Lutwama', 'Nakanwagi', 'Ssemakula'];

    private const GIVEN = ['Samuel', 'Sarah', 'Johnson', 'Grace', 'Peter', 'Mary', 'David', 'Rebecca', 'Joseph', 'Esther', 'Daniel', 'Ruth', 'Moses', 'Joy', 'Isaac', 'Florence', 'Emmanuel', 'Alice', 'James', 'Beatrice', 'George', 'Harriet', 'Henry', 'Irene', 'John', 'Judith', 'Kenneth', 'Lilian', 'Micheal', 'Norah', 'Patrick', 'Proscovia', 'Richard', 'Susan', 'Thomas', 'Victoria', 'Wilson', 'Agnes', 'Fred', 'Dorothy', 'Charles'];

    private int $nameIdx = 0;

    private array $stats = ['submitted' => 0, 'draft' => 0, 'returned' => 0, 'failed' => 0];

    public function run(): void
    {
        $conference = Conference::query()->where('slug', 'cuc')->firstOrFail();

        app(CurrentConference::class)->within($conference->id, function () use ($conference) {
            $this->seedPeople($conference);
            $this->seedReports($conference);
            $this->seedAnnouncementsAndApplicants($conference);
        });

        $this->command?->info('Demo data seeded: '.json_encode($this->stats));
    }

    // ---------------------------------------------------------------- people

    private array $pastorsByDistrict = [];

    private array $zoneLeaders = [];

    private function seedPeople(Conference $conference): void
    {
        // Executive officers + admin.
        // Officers hold a posting in their office, which is how they receive reports (D27, D40).
        foreach ([
            ['Pr. Samuel Kajjoba', 'president@cuc.org', Access::PRESIDENT],
            ['Pr. Johnson Mayanja', 'secretary@cuc.org', Access::EXECUTIVE_SECRETARY],
            ['Sarah Namazzi', 'treasurer@cuc.org', Access::EXECUTIVE_TREASURER],
        ] as [$name, $email, $role]) {
            $officer = $this->account($name, $email, $role, $conference->id);
            $office = Department::query()->where('key', $role)->first();
            if ($office) {
                Posting::query()->firstOrCreate(
                    ['user_id' => $officer->id, 'post_type' => Posting::TYPE_UNIT, 'department_id' => $office->id],
                    ['conference_id' => $conference->id, 'position' => $role, 'status' => 'active', 'starts_on' => now()->subYears(2)->toDateString()],
                );
            }
        }
        $this->account('Kato Elvis', 'admin@cuc.org', Access::IT_ADMIN, $conference->id);

        // One departmental director per department, membership included.
        $directors = [
            'youth_chaplaincy_music' => ['Pr. Daniel Ssempijja', 'youth@cuc.org'],
            'education_parl' => ['Mrs. Grace Nalwoga', 'education@cuc.org'],
            'stewardship_development_pgd' => ['Pr. Peter Mukisa', 'stewardship@cuc.org'],
            'personal_ministry_amr_men' => ['Pr. Moses Kigozi', 'personalministries@cuc.org'],
            'ministerial_family' => ['Pr. Joseph Ssekandi', 'ministerial@cuc.org'],
            'health_ministries' => ['Dr. Ruth Namono', 'health@cuc.org'],
            'women_children' => ['Mrs. Florence Babirye', 'women@cuc.org'],
            'communication_asi' => ['Mr. Kenneth Luwaga', 'communication@cuc.org'],
        ];
        foreach ($directors as $deptKey => [$name, $email]) {
            $dept = Department::query()->where('key', $deptKey)->first();
            if (! $dept) {
                continue;
            }
            $user = $this->account($name, $email, Access::DEPARTMENTAL_DIRECTOR, $conference->id);
            Posting::query()->firstOrCreate(
                ['user_id' => $user->id, 'post_type' => Posting::TYPE_UNIT, 'department_id' => $dept->id],
                ['conference_id' => $conference->id, 'position' => 'director', 'status' => 'active', 'starts_on' => now()->subYears(2)->toDateString()],
            );
        }

        // Zone leaders — dual-hatted for the four zones (also pastors of a home
        // district, so the "My district | My zone" switcher shows), the station
        // director of South Buganda carries no district.
        $zoneEmails = ['KMZ' => 'kmz@cuc.org', 'CKZ' => 'ckz@cuc.org', 'SKZ' => 'skz@cuc.org', 'EKZ' => 'ekz@cuc.org', 'SBS' => 'sbs@cuc.org'];
        foreach (Zone::query()->orderBy('sort')->get() as $zone) {
            $leader = $this->account($this->personName('Pr.'), $zoneEmails[$zone->code] ?? "zone{$zone->id}@cuc.org", Access::ZONE_LEADER, $conference->id);
            Posting::query()->firstOrCreate(
                ['user_id' => $leader->id, 'post_type' => Posting::TYPE_ZONE, 'zone_id' => $zone->id],
                ['conference_id' => $conference->id, 'position' => Posting::ZONE_LEADER, 'status' => 'active', 'starts_on' => now()->subYears(2)->toDateString()],
            );
            $this->zoneLeaders[$zone->id] = $leader;
        }

        // District pastors for every district; zone leaders take the first
        // district of their zone (dual hat), everyone else a fresh account.
        $showcaseDone = false;
        foreach (District::query()->with('zone')->orderBy('id')->get() as $district) {
            $zone = $district->zone;
            $leader = $this->zoneLeaders[$zone->id] ?? null;
            $isLeaderHome = $zone->type === 'zone' && $leader && ! isset($this->pastorsByDistrict[$district->id]) && $district->id === $zone->districts()->orderBy('id')->value('id');

            if ($isLeaderHome) {
                $pastor = $leader;
            } else {
                [$email, $name] = ! $showcaseDone && $district->name === 'Kireka'
                    ? ['pastor@cuc.org', 'Pr. Donald Kireka']
                    : [null, $this->personName('Pr.')];
                $pastor = $this->account($name, $email ?? $this->emailFor($name), Access::DISTRICT_PASTOR, $conference->id);
                if ($district->name === 'Kireka') {
                    $showcaseDone = true;
                }
            }

            Posting::query()->firstOrCreate(
                ['user_id' => $pastor->id, 'district_id' => $district->id],
                ['conference_id' => $conference->id, 'position' => 'district_pastor', 'status' => 'active', 'starts_on' => now()->subYears(2)->toDateString()],
            );
            $this->pastorsByDistrict[$district->id] = $pastor;

            // Larger districts get an associate too.
            if ($district->churches()->count() >= 6) {
                $assocName = $this->personName('Pr.');
                $assoc = $this->account($assocName, $district->name === 'Kireka' ? 'associate@cuc.org' : $this->emailFor($assocName), Access::ASSOCIATE_PASTOR, $conference->id);
                Posting::query()->firstOrCreate(
                    ['user_id' => $assoc->id, 'district_id' => $district->id],
                    ['conference_id' => $conference->id, 'position' => 'associate_pastor', 'status' => 'active', 'starts_on' => now()->subYear()->toDateString()],
                );
            }
        }
    }

    private function personName(string $prefix = ''): string
    {
        $given = self::GIVEN[$this->nameIdx % count(self::GIVEN)];
        $family = self::FIRST[($this->nameIdx * 7 + 3) % count(self::FIRST)];
        $this->nameIdx++;

        return trim("{$prefix} {$given} {$family}");
    }

    private function emailFor(string $name): string
    {
        $clean = strtolower(preg_replace('/[^a-zA-Z ]/', '', $name));
        $parts = array_values(array_filter(explode(' ', $clean)));

        return implode('.', array_slice($parts, -2)).'@cuc.org';
    }

    private function account(string $name, string $email, string $role, int $conferenceId): User
    {
        $user = User::query()->firstOrCreate(
            ['email' => $email, 'conference_id' => $conferenceId],
            ['name' => $name, 'password' => self::PASSWORD, 'status' => 'approved', 'policy_accepted_at' => now()],
        );
        $registrar = app(PermissionRegistrar::class);
        $previous = $registrar->getPermissionsTeamId();
        $registrar->setPermissionsTeamId($conferenceId);
        if (! $user->hasRole($role)) {
            $user->assignRole($role);
        }
        $registrar->setPermissionsTeamId($previous);

        return $user;
    }

    // ---------------------------------------------------------------- reports

    private function seedReports(Conference $conference): void
    {
        $districts = District::query()->orderBy('id')->get();
        $officer = User::query()->where('email', 'secretary@cuc.org')->first();

        // Coverage matrix: [form, [period offsets], coverage fraction].
        // Period offsets are months/quarters back from the current one.
        $plan = [
            ['church_monthly', [0], 0.75],
            ['church_monthly', [1], 0.45],
            ['church_monthly', [2], 0.30],
            ['monthly_financial', [0], 0.65],
            ['monthly_financial', [1], 0.35],
            ['district_monthly', [0], 0.4],
            ['youth_m', [0, 1], 0.3],
            ['secretary_stats_q', [0, 1], 0.55],
            ['sabbath_school_q', [0, 1], 0.5],
            ['stewardship_q', [0], 0.4],
            ['youth_q', [0], 0.35],
            ['personal_ministries_q', [0], 0.35],
            ['church_tithe_q', [0, 1], 0.4],
            ['development_h', [0], 0.3],
            ['digital_media_q', [0], 0.3],
            ['land_q', [0], 0.25],
            ['womens_ministries_q', [0, 1], 0.8], // zone-level, few subjects
        ];

        foreach ($plan as [$formKey, $offsets, $coverage]) {
            $form = Form::query()->where('key', $formKey)->first();
            if (! $form) {
                $this->command?->warn("form {$formKey} not published — skipped");

                continue;
            }
            foreach ($offsets as $offset) {
                $period = $this->periodBack($form->cycle, $offset);
                if (! $period) {
                    continue;
                }
                if ($form->subjectLevelFor($period) === 'zone') {
                    foreach (Zone::query()->orderBy('sort')->get() as $i => $zone) {
                        if (($i % 10) / 10 >= $coverage && $i !== 0) {
                            continue;
                        }
                        $leader = $this->zoneLeaders[$zone->id] ?? null;
                        if (! $leader) {
                            continue;
                        }
                        $this->fileReport($form, $period, $leader, $officer, $i);
                    }
                } else {
                    foreach ($districts as $i => $district) {
                        // Deterministic spread: a stable hash of the district index
                        // decides participation, so coverage fractions hold without
                        // randomness changing per run.
                        if ((($i * 37 + 11) % 100) / 100 >= $coverage) {
                            continue;
                        }
                        $pastor = $this->pastorsByDistrict[$district->id] ?? null;
                        if (! $pastor) {
                            continue;
                        }
                        $this->fileReport($form, $period, $pastor, $officer, $i);
                    }
                }
            }
        }
    }

    /** The period $offset cycles before the current one of this cycle. */
    private function periodBack(string $cycle, int $offset): ?Period
    {
        return Period::query()
            ->where('cycle', $cycle)
            ->where('year', '<=', now()->year)
            ->orderByDesc('year')
            ->orderByDesc('number')
            ->skip($offset)
            ->first();
    }

    /**
     * File one report through the real machinery: draft → generated answers →
     * save → submit, then shape the lifecycle state (backdate, some returned).
     */
    private function fileReport(Form $form, Period $period, User $author, User $officer, int $salt): void
    {
        try {
            $submission = SubmissionService::draft($author, $form, $period);
        } catch (\Throwable) {
            return; // no fill rights etc. — not a demo concern
        }
        if ($submission->status === 'submitted') {
            return;
        }

        $answers = $this->generateAnswers($submission);
        try {
            $submission = SubmissionService::saveDraft($submission, $answers, [], $author);

            // Per-church forms gate submission on every row being marked filled —
            // syncRowStatus promotes complete rows automatically.
            if (! empty($submission->formVersion->definition['row_statuses']) && $submission->district_id) {
                foreach (Church::query()->whereIn('id', StructureTimeline::churchIds((int) $submission->district_id, $submission->period->starts_on->toDateString()))->get() as $church) {
                    SubmissionService::syncRowStatus($submission, $church, $author);
                }
            }
        } catch (\Throwable $e) {
            $this->stats['failed']++;
            $this->command?->warn("save failed {$form->key}/{$period->id}: ".$e->getMessage());

            return;
        }

        // Lifecycle: roughly 1 in 9 stays a draft in progress, 1 in 8 is
        // returned for correction, the rest go in.
        $mod = ($submission->id + $salt) % 24;
        if ($mod === 0) {
            $this->stats['draft']++;

            return;
        }

        $notificationsBefore = (int) DB::table('app_notifications')->max('id');
        try {
            $violations = SubmissionService::preview($submission)['violations'] ?? [];
            $warningIds = array_column(array_filter($violations, fn ($v) => $v['severity'] === 'warning'), 'id');
            $submission = SubmissionService::submit($submission, $author, $warningIds);
        } catch (\Throwable $e) {
            // A straggler that fails checks simply stays a draft — realistic.
            $this->stats['draft']++;

            return;
        }

        // Backdate submission into the period's filing window so on-time/late
        // spreads realistically: most before the due date, some after.
        $due = $period->due_on ? Carbon::parse($period->due_on) : now();
        $late = ($submission->id + $salt) % 6 === 0;
        $at = $late ? $due->copy()->addDays(rand(1, 12)) : $due->copy()->subDays(rand(1, 9));
        if ($at->gt(now())) {
            $at = now()->subHours(rand(2, 50));
        }
        $submission = $this->backdateSend($submission, $at, $late, $notificationsBefore);

        if ($mod === 3) {
            // Returned for correction with a plausible officer note.
            try {
                SubmissionService::returnToAuthor($submission->refresh(), $officer, $this->returnNote($form->key));
                $this->stats['returned']++;

                return;
            } catch (\Throwable) {
                // fall through to submitted
            }
        }

        $this->stats['submitted']++;
    }

    /**
     * Move one just-made send to $at, with everything the send wrote at the same moment, so the
     * demo shows one date per send: the submission's sent times, the send's history row, the
     * treasurer's confirmation, the "report submitted" notifications and the metrics. The draft
     * work (the submission's creation and its church rows) moves to a little before the send; the
     * edit window keeps its length. Audit log rows are never changed: they record when the seeder
     * ran. Demo data only.
     */
    private function backdateSend(Submission $submission, Carbon $at, bool $late, int $notificationsBefore): Submission
    {
        $sentAt = $submission->submitted_at;
        $shift = fn ($value) => $value === null ? null : $at->copy()->addSeconds((int) $sentAt->diffInSeconds($value));
        $started = $at->copy()->subHours(rand(2, 30));
        $id = $submission->id;

        DB::table('submissions')->where('id', $id)->update([
            'submitted_at' => $at,
            'first_submitted_at' => $shift($submission->first_submitted_at),
            'edit_window_ends_at' => $shift($submission->edit_window_ends_at),
            'finalised_at' => $shift($submission->finalised_at),
            'is_late' => $late,
            'created_at' => $started,
            'updated_at' => $at,
        ]);

        // The send's history row (submit or resubmit), the latest version.
        $version = DB::table('submission_revisions')->where('submission_id', $id)->max('version');
        DB::table('submission_revisions')->where('submission_id', $id)->where('version', $version)
            ->whereIn('action', ['submit', 'resubmit'])
            ->update(['created_at' => $at, 'updated_at' => $at]);

        // The treasurer's confirmation, which the send is (D3).
        DB::table('submission_signoffs')->where('submission_id', $id)->whereNull('cleared_at')
            ->where('user_id', $submission->submitted_by)
            ->update(['signed_at' => $at, 'created_at' => $at, 'updated_at' => $at]);

        DB::table('app_notifications')->where('id', '>', $notificationsBefore)
            ->whereIn('type', ['report_submitted', 'report_resubmitted'])
            ->where('data->submission_id', $id)
            ->update(['created_at' => $at, 'updated_at' => $at]);

        DB::table('metrics')->where('submission_id', $id)->update(['created_at' => $at, 'updated_at' => $at]);

        DB::table('submission_rows')->where('submission_id', $id)
            ->update(['row_updated_at' => $started, 'created_at' => $started, 'updated_at' => $started]);

        return $submission->refresh();
    }

    private function returnNote(string $formKey): string
    {
        return match ($formKey) {
            'church_monthly', 'secretary_stats_q' => 'Please recheck the membership figures for your churches — some rows do not tally with the carried-forward totals.',
            'monthly_financial' => 'The remittance figures do not agree with the bank statements. Please confirm the tithe amount and resubmit.',
            default => 'Some entries appear incomplete or inconsistent. Kindly review the highlighted figures and resubmit.',
        };
    }

    /** Officers need something in the approval queue and on the announcements board. */
    private function seedAnnouncementsAndApplicants(Conference $conference): void
    {
        $president = User::query()->where('email', 'president@cuc.org')->first();
        foreach ([
            ['Year-End Thanksgiving Sabbath', 'All districts are reminded of the thanksgiving service on the last Sabbath of the year. Please report attendance through the monthly report as usual.', 'everyone'],
            ['December Reporting Deadline', 'Monthly church reports for December are due by the 5th of January. District pastors with challenges should contact their zone leaders before the deadline.', 'pastors'],
            ['Treasury: Remittance reconciliation', 'The treasury office is reconciling November remittances. Districts with outstanding balances will be contacted directly by the secretariat.', 'officers'],
        ] as [$title, $body, $audience]) {
            Announcement::query()->firstOrCreate(
                ['title' => $title, 'conference_id' => $conference->id],
                ['body' => $body, 'audience' => $audience, 'author_id' => $president?->id, 'published_at' => now()->subDays(rand(1, 6))],
            );
        }

        // Three applicants waiting in the officers' approval queue.
        $applicants = [
            ['Pr. Ronald Ssemakula', 'ronald.ssemakula@cuc.org', 'district_pastor', false],
            ['Ms. Brenda Nakyagaba', 'brenda.nakyagaba@cuc.org', 'associate_pastor', false],
            ['Pr. Geoffrey Mwesige', 'geoffrey.mwesige@cuc.org', 'district_pastor', true],
        ];
        $idx = 0;
        foreach ($applicants as [$name, $email, $position, $claims]) {
            $district = District::query()->orderBy('id')->skip(5 + $idx * 9)->first();
            $idx++;
            if (! $district) {
                continue;
            }
            try {
                app(RegistrationService::class)->register([
                    'name' => $name, 'email' => $email, 'phone' => '+2567'.str_pad((string) rand(10000000, 99999999), 8, '0', STR_PAD_LEFT),
                    'password' => self::PASSWORD, 'zone_id' => $district->zone_id, 'district_id' => $district->id,
                    'position' => $position, 'claims_zone_leadership' => $claims, 'accept_policy' => true,
                ]);
            } catch (\Throwable) {
                // already registered on a re-run — fine
            }
        }
    }

    // ---------------------------------------------------------- answer generation

    /**
     * Walk the form definition and produce plausible answers for every editable
     * input. Calculated/read-only cells are left to the server — it recalculates
     * on save, so totals stay internally consistent by construction.
     */
    private function generateAnswers(Submission $submission): array
    {
        $definition = $submission->formVersion->definition;
        $existing = $submission->answers ?? [];
        $out = [];
        foreach ($definition['sections'] ?? [] as $section) {
            $out[$section['key']] = $this->fillSection($section, $existing[$section['key']] ?? [], $submission);
        }

        return $out;
    }

    private function fillSection(array $section, mixed $existing, Submission $submission): mixed
    {
        return match ($section['layout'] ?? 'fields') {
            'table' => $this->fillFixedTable($section),
            'matrix' => $this->fillMatrix($section),
            'church_table' => $this->fillChurchTable($section, is_array($existing) ? $existing : []),
            'repeating_table' => $this->fillRepeating($section),
            'two_column_items' => $this->fillItems($section),
            'blocks' => $this->fillBlocks($section, is_array($existing) ? $existing : []),
            default => $this->fillFields($section),
        };
    }

    private function fillFields(array $section): array
    {
        $out = [];
        foreach ($section['fields'] ?? [] as $field) {
            if (! $this->editable($field)) {
                continue;
            }
            $out[$field['key']] = $this->valueFor($field);
        }

        return $out;
    }

    /** `table` rows are scalar labelled fields (the no/indicator/value columns are visual only). */
    private function fillFixedTable(array $section): array
    {
        $out = [];
        foreach ($section['rows'] ?? [] as $row) {
            if (! $this->editable($row)) {
                continue;
            }
            $out[$row['key']] = $this->valueFor($row);
        }

        return $out;
    }

    /** `matrix` is a true grid: rows × input columns. */
    private function fillMatrix(array $section): array
    {
        $out = [];
        foreach ($section['rows'] ?? [] as $row) {
            if (! is_string($row['key'] ?? null)) {
                continue; // a heading row of the grid
            }
            foreach ($section['columns'] ?? [] as $col) {
                if (! $this->editable($col)) {
                    continue;
                }
                $out[$row['key']][$col['key']] = $this->valueFor($col);
            }
        }

        return $out;
    }

    private function fillChurchTable(array $section, array $existing): array
    {
        // Rows were seeded into the draft by the carry-forward prefill — reuse
        // exactly those keys so church ids line up with the register.
        $out = [];
        foreach (array_keys($existing) as $rowKey) {
            if ($rowKey === '_totals' || ! str_starts_with((string) $rowKey, 'church_')) {
                continue;
            }
            // Church size varies the figures believably: big first churches,
            // smaller plants later in the register.
            $size = 0.5 + ((crc32((string) $rowKey) % 100) / 100);
            foreach ($section['columns'] ?? [] as $col) {
                if (! $this->editable($col)) {
                    continue;
                }
                $carried = $existing[$rowKey][$col['key']] ?? null;
                if (! empty($col['carry_forward']) && $carried !== null && $carried !== '') {
                    $out[$rowKey][$col['key']] = $carried;

                    continue;
                }
                $out[$rowKey][$col['key']] = $this->valueFor($col, $size);
            }
            // Preserve the prefilled church display name.
            if (isset($existing[$rowKey]['_church_name'])) {
                $out[$rowKey]['_church_name'] = $existing[$rowKey]['_church_name'];
            }
        }

        return $out;
    }

    private function fillRepeating(array $section): array
    {
        $rows = [];
        $count = rand(2, 4);
        for ($i = 0; $i < $count; $i++) {
            $row = [];
            foreach ($section['columns'] ?? [] as $col) {
                if (! $this->editable($col)) {
                    continue;
                }
                $row[$col['key']] = $this->valueFor($col);
            }
            $rows[] = $row;
        }

        return $rows;
    }

    private function fillItems(array $section): array
    {
        $out = [];
        foreach ($section['items'] ?? [] as $item) {
            if (is_string($item['key'] ?? null)) {
                $out[$item['key']] = $this->valueFor($item);
            }
        }

        return $out;
    }

    private function fillBlocks(array $section, array $existing): array
    {
        // The prefill seeds one block per church — fill exactly those so the
        // stored scope (per-church vs district) stays coherent. Fallback: one
        // district block.
        $keys = array_filter(array_keys($existing), fn ($k) => is_array($existing[$k] ?? null) && $k !== '_meta');
        if ($keys === []) {
            $keys = ['_district'];
        }
        $out = [];
        foreach ($keys as $blockKey) {
            $block = [];
            foreach ($section['block_sections'] ?? [] as $inner) {
                $block[$inner['key']] = $this->fillSection($inner, $existing[$blockKey][$inner['key']] ?? [], new Submission);
            }
            $out[$blockKey] = $block;
        }

        return $out;
    }

    // ------------------------------------------------------------- value heuristics

    /**
     * A typed input the reporter fills. Keyless markers (heading, blank, static_text) and
     * computed or read-only items are never answers.
     */
    private function editable(array $field): bool
    {
        if (! is_string($field['key'] ?? null) || ! empty($field['calc']) || ! empty($field['read_only'])) {
            return false;
        }

        return in_array($field['type'] ?? '', ['integer', 'decimal', 'percent', 'currency', 'text', 'long_text', 'date', 'choice', 'single_choice', 'multi_choice', 'checkbox_group', 'boolean', 'declaration', 'yes_no'], true);
    }

    private function valueFor(array $field, float $scale = 1.0): mixed
    {
        $key = (string) ($field['key'] ?? '');
        $type = $field['type'] ?? 'integer';

        return match ($type) {
            'currency' => $this->moneyValue($key, $scale),
            'integer' => $this->intValue($key, $scale),
            'decimal', 'percent' => rand(40, 98),
            'date' => now()->subDays(rand(3, 40))->toDateString(),
            'choice', 'single_choice' => $this->choiceValue($field),
            'multi_choice', 'checkbox_group' => array_values(array_filter([$this->choiceValue($field)], fn ($v) => $v !== null)),
            'boolean' => rand(0, 100) < 80,
            'declaration' => true,
            'yes_no' => rand(0, 100) < 85 ? 'yes' : 'no',
            'long_text' => $this->textValue($key, true),
            default => $this->textValue($key, false),
        };
    }

    private function moneyValue(string $key, float $scale): int
    {
        $base = match (true) {
            str_contains($key, 'received') => rand(1000, 3000),
            str_contains($key, 'remitted') => rand(300, 950),
            str_contains($key, 'tithe') && ! str_contains($key, 'ytd') => rand(400, 2600),
            str_contains($key, 'ytd') => rand(2400, 18000),
            str_contains($key, 'offering') || str_contains($key, 'camp') => rand(150, 1200),
            str_contains($key, 'expense') => rand(200, 1500),
            default => rand(100, 1600),
        };

        return (int) (round($base * $scale / 10) * 10 * 1000);
    }

    private function intValue(string $key, float $scale): int
    {
        // Membership-roll arithmetic must balance: a large opening roll plus modest
        // additions minus small losses keeps the end-of-quarter figure positive.
        if (in_array($key, ['3a', '3b', '3c'], true)) {
            return max(1, (int) round(rand(60, 300) * $scale));
        }
        if (in_array($key, ['4a', '4b', '4c', '4d'], true)) {
            return rand(2, 15);
        }
        if (in_array($key, ['5a', '5b', '5c', '5d', '5e'], true)) {
            return rand(0, 6);
        }
        $base = match (true) {
            str_contains($key, 'membership') || str_contains($key, 'members') => rand(70, 380),
            str_contains($key, 'ytd') || str_contains($key, 'baptisms') => rand(2, 30),
            str_contains($key, 'returners') => rand(5, 60),
            str_contains($key, 'groups') => rand(4, 24),
            str_contains($key, 'lessons') || str_contains($key, 'devotions') => rand(10, 90),
            str_contains($key, 'locator') || str_contains($key, 'congregations') => rand(2, 14),
            default => rand(1, 30),
        };

        return max(1, (int) round($base * $scale));
    }

    private function textValue(string $key, bool $long): string
    {
        if (preg_match('/name|pastor|leader|minister|secretary|treasurer|sign|director|elder|head/i', $key)) {
            return $this->personName();
        }
        if (preg_match('/phone|tel/i', $key)) {
            return '+2567'.str_pad((string) rand(0, 99999999), 8, '0', STR_PAD_LEFT);
        }
        if (preg_match('/place|location|village|venue|town|district/i', $key)) {
            return ['Kampala', 'Entebbe', 'Mukono', 'Masaka', 'Jinja', 'Wakiso'][$this->nameIdx % 6];
        }
        if ($long) {
            return 'The department carried out its planned activities for the period. Visits were made to the churches, members were encouraged, and the work is progressing well despite limited resources.';
        }

        return ['Regular report', 'As planned', 'See attached notes', 'Work in progress'][$this->nameIdx % 4];
    }

    private function choiceValue(array $field): mixed
    {
        $options = $field['options'] ?? [];
        if ($options === []) {
            return null;
        }

        return $options[array_rand($options)]['value'] ?? null;
    }
}
