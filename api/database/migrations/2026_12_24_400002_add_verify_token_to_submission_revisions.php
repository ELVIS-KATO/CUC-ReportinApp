<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * L112, D13: every sent version of a report (a submit, resubmit or edit revision) carries a random
 * 32-character verify token, printed in the footer of that version (`<app url>/v/<token>`).
 *
 * Backfill: every existing sent revision, soft-deleted included, gets its own token, so a report
 * printed again today carries one. No other column changes; `down()` drops the column.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('submission_revisions', function (Blueprint $table) {
            $table->char('verify_token', 32)->nullable()->after('note');
            $table->unique('verify_token', 'submission_revisions_verify_token_unique');
        });

        DB::table('submission_revisions')
            ->whereIn('action', ['submit', 'resubmit', 'edit'])
            ->whereNull('verify_token')
            ->orderBy('id')
            ->select('id')
            ->chunkById(500, function ($rows) {
                foreach ($rows as $row) {
                    DB::table('submission_revisions')->where('id', $row->id)->update(['verify_token' => Str::random(32)]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('submission_revisions', function (Blueprint $table) {
            $table->dropUnique('submission_revisions_verify_token_unique');
            $table->dropColumn('verify_token');
        });
    }
};
