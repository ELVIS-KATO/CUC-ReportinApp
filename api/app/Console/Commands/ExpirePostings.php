<?php

namespace App\Console\Commands;

use App\Models\Conference;
use App\Services\Postings\PostingService;
use App\Support\CurrentConference;
use Illuminate\Console\Command;

/** Nightly (D31): postings whose end date has passed are marked ended and their roles follow. */
class ExpirePostings extends Command
{
    protected $signature = 'postings:expire';

    protected $description = 'End postings whose end date has passed and drop roles no longer held';

    public function handle(): int
    {
        $count = 0;
        Conference::query()->each(function (Conference $conference) use (&$count) {
            $count += app(CurrentConference::class)->within($conference->id, fn () => PostingService::expire());
        });
        $this->info("Ended {$count} posting(s).");

        return self::SUCCESS;
    }
}
