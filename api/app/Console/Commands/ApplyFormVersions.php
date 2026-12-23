<?php

namespace App\Console\Commands;

use App\Models\Conference;
use App\Models\Form;
use App\Support\CurrentConference;
use Illuminate\Console\Command;

/**
 * Daily (D65, D70): the form row shows the cycle and subject level of the version that governs
 * today, so lists, reminders and dashboards switch on the day a new version applies.
 */
class ApplyFormVersions extends Command
{
    protected $signature = 'forms:apply-versions';

    protected $description = 'Copy the governing version\'s cycle and subject level onto each form';

    public function handle(): int
    {
        Conference::query()->each(function (Conference $conference) {
            app(CurrentConference::class)->within($conference->id, fn () => Form::query()->get()->each(fn (Form $f) => $f->syncGoverningShape()));
        });

        return self::SUCCESS;
    }
}
