<?php

namespace App\Console\Commands;

use App\Models\Conference;
use App\Services\Treasury\Retention;
use App\Support\CurrentConference;
use Illuminate\Console\Command;

/**
 * Phase 11 (D47, L303.6): monthly, the givers' retention. Until a system owner confirms the period
 * (`privacy.retention_confirmed`) it only reports what it would anonymise, by church and year.
 * D101 (L342.6): while the action is `keep` it removes nothing and says so.
 */
class RunPrivacyRetention extends Command
{
    protected $signature = 'privacy:retention {--conference= : one conference id}';

    protected $description = 'Remove givers\' names from cash-book rows older than the retention period (counts only until confirmed)';

    public function handle(): int
    {
        $only = $this->option('conference');
        Conference::query()->when($only !== null, fn ($q) => $q->whereKey((int) $only))->orderBy('id')
            ->each(function (Conference $conference) {
                $result = app(CurrentConference::class)->within($conference->id, fn () => Retention::run((int) $conference->id));
                if ($result['kept']) {
                    // D101 (L342.6): the owner keeps everything as it is.
                    $this->info("Conference {$conference->id}: Kept: nothing is removed (retention action is keep).");

                    return;
                }
                $verb = $result['confirmed'] ? 'Anonymised' : 'Would anonymise (not confirmed)';
                $this->info("Conference {$conference->id}: {$verb} {$result['rows']} row(s) before {$result['cutoff']}; {$result['givers']} giver(s).");
                foreach ($result['by_church'] as $churchId => $years) {
                    foreach ($years as $year => $count) {
                        $this->line("  church {$churchId}, {$year}: {$count}");
                    }
                }
            });

        return self::SUCCESS;
    }
}
