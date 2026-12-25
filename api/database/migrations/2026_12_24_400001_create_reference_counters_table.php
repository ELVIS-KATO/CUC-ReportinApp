<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * L112, D13: the reference number sequence per conference and per year, allocated under a row lock
 * so two reports sent at the same moment never get the same number. The format is unchanged
 * (PREFIX-YEAR-CYCLE-SUBJECT-SEQ); every reference already issued stays as it is.
 *
 * Backfill (frozen, no app code): one row per conference and period year that has references,
 * starting at the highest sequence already printed for that year (the trailing digits of the
 * reference), soft-deleted reports included, so a new number never repeats an old one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reference_counters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conference_id')->constrained();
            $table->unsignedSmallInteger('year');
            $table->unsignedInteger('last_value')->default(0);
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['conference_id', 'year'], 'reference_counters_unique');
        });

        $highest = [];
        DB::table('submissions')
            ->join('periods', 'periods.id', '=', 'submissions.period_id')
            ->whereNotNull('submissions.reference_no')
            ->select(['submissions.id', 'submissions.conference_id', 'periods.year', 'submissions.reference_no'])
            ->orderBy('submissions.id')
            ->chunk(1000, function ($rows) use (&$highest) {
                foreach ($rows as $row) {
                    if (preg_match('/-(\d{1,9})$/', (string) $row->reference_no, $m) !== 1) {
                        continue;
                    }
                    $key = $row->conference_id.':'.$row->year;
                    $highest[$key] = max($highest[$key] ?? 0, (int) $m[1]);
                }
            });

        $now = now();
        foreach ($highest as $key => $value) {
            [$conferenceId, $year] = explode(':', $key);
            DB::table('reference_counters')->insert([
                'conference_id' => (int) $conferenceId,
                'year' => (int) $year,
                'last_value' => $value,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('reference_counters');
    }
};
