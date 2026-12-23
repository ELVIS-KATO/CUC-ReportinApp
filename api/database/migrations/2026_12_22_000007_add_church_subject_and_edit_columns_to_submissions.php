<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * D24, D26, D35, D50, D63: church-level subjects (church_id; subject_key covers church:<id>), who
 * sent first, the edit window, the Edited badge and treasury finalisation. Existing rows keep the
 * same subject_key value.
 */
return new class extends Migration
{
    public function up(): void
    {
        // The form_id foreign key leans on the unique index; give it its own index first.
        Schema::table('submissions', function (Blueprint $table) {
            $table->index('form_id', 'submissions_form_id_p1_index');
        });
        Schema::table('submissions', function (Blueprint $table) {
            $table->dropUnique('submissions_subject_unique');
        });
        Schema::table('submissions', function (Blueprint $table) {
            $table->dropColumn('subject_key');
        });
        Schema::table('submissions', function (Blueprint $table) {
            $table->foreignId('church_id')->nullable()->after('zone_id')->constrained();
            $table->string('subject_key', 64)->after('church_id')->storedAs(
                "concat(subject_type, ':', case subject_type when 'church' then church_id when 'district' then district_id else zone_id end)"
            );
            $table->foreignId('first_submitted_by')->nullable()->after('submitted_at')->constrained('users');
            $table->timestamp('first_submitted_at')->nullable()->after('first_submitted_by');
            $table->timestamp('edit_window_ends_at')->nullable()->after('received_by');
            $table->unsignedInteger('edit_count')->default(0)->after('edit_window_ends_at');
            $table->timestamp('last_edited_at')->nullable()->after('edit_count');
            $table->foreignId('last_edited_by')->nullable()->after('last_edited_at')->constrained('users');
            $table->timestamp('finalised_at')->nullable()->after('last_edited_by');
            $table->unique(['form_id', 'period_id', 'subject_key', 'alive_key'], 'submissions_subject_unique');
        });

        $firsts = DB::table('submission_revisions')->where('action', 'submit')
            ->selectRaw('submission_id, min(version) as v')->groupBy('submission_id')->get();
        foreach ($firsts as $first) {
            $revision = DB::table('submission_revisions')->where('submission_id', $first->submission_id)->where('version', $first->v)->first();
            DB::table('submissions')->where('id', $first->submission_id)->update([
                'first_submitted_by' => $revision->actor_id, 'first_submitted_at' => $revision->created_at,
            ]);
        }
        DB::table('submissions')->whereNull('first_submitted_at')->whereNotNull('submitted_at')
            ->update(['first_submitted_by' => DB::raw('submitted_by'), 'first_submitted_at' => DB::raw('submitted_at')]);
        // Only reports sent in the last 48 hours keep an open window (design 6.1; N16 asks about the rest).
        DB::table('submissions')->where('status', 'submitted')->where('submitted_at', '>=', now()->subHours(48))
            ->update(['edit_window_ends_at' => DB::raw('date_add(submitted_at, interval 48 hour)')]);
    }

    public function down(): void
    {
        Schema::table('submissions', function (Blueprint $table) {
            $table->dropUnique('submissions_subject_unique');
        });
        Schema::table('submissions', function (Blueprint $table) {
            $table->dropColumn('subject_key');
            $table->dropConstrainedForeignId('church_id');
            $table->dropConstrainedForeignId('first_submitted_by');
            $table->dropConstrainedForeignId('last_edited_by');
            $table->dropColumn(['first_submitted_at', 'edit_window_ends_at', 'edit_count', 'last_edited_at', 'finalised_at']);
        });
        Schema::table('submissions', function (Blueprint $table) {
            $table->string('subject_key', 64)->after('zone_id')->storedAs(
                "concat(subject_type, ':', if(subject_type = 'district', district_id, zone_id))"
            );
            $table->unique(['form_id', 'period_id', 'subject_key', 'alive_key'], 'submissions_subject_unique');
        });
        Schema::table('submissions', function (Blueprint $table) {
            $table->dropIndex('submissions_form_id_p1_index');
        });
    }
};
