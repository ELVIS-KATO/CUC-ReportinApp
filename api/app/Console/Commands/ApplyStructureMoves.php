<?php

namespace App\Console\Commands;

use App\Models\Conference;
use App\Services\Structure\StructureService;
use Illuminate\Console\Command;

/**
 * Hourly (L17, L18, L84): a move dated in the future is already on the placement timeline; once its
 * date has come in the conference's own timezone (ConferenceClock) this copies the placement in
 * force onto `churches.district_id` and `districts.zone_id`, so the readers of the current placement
 * (postings, giving access, lists) follow. Idempotent; audited per item; an item that fails is logged
 * and tried again on the next run while the others apply.
 */
class ApplyStructureMoves extends Command
{
    protected $signature = 'structure:apply-moves';

    protected $description = 'Apply church and district moves whose date has come';

    public function handle(): int
    {
        $applied = 0;
        Conference::query()->each(function (Conference $conference) use (&$applied) {
            $applied += StructureService::applyDueMoves($conference->id);
        });
        $this->info("Applied {$applied} move(s).");

        return self::SUCCESS;
    }
}
