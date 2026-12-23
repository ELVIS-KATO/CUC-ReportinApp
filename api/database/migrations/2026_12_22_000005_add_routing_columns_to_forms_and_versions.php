<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * D3, D45, D65, D70: a form version carries its own cycle and subject level and the date it applies
 * from, so a new version can change them from a chosen period while older reports keep theirs.
 * applies_from = the day after publishing reproduces today's "published before the period starts".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('forms', function (Blueprint $table) {
            $table->boolean('requires_sign_off')->default(false)->after('due_rule');
            $table->string('filler', 16)->default('pastorate')->after('requires_sign_off');
        });
        Schema::table('form_versions', function (Blueprint $table) {
            $table->string('cycle', 16)->nullable()->after('version');
            $table->string('subject_level', 16)->nullable()->after('cycle');
            $table->date('applies_from')->nullable()->after('published_at');
            $table->boolean('applies_to_current_period')->default(false)->after('applies_from');
        });

        foreach (DB::table('forms')->get(['id', 'cycle', 'subject_level']) as $form) {
            DB::table('form_versions')->where('form_id', $form->id)->update([
                'cycle' => $form->cycle, 'subject_level' => $form->subject_level,
            ]);
        }
        foreach (DB::table('form_versions')->whereNotNull('published_at')->get(['id', 'published_at']) as $v) {
            DB::table('form_versions')->where('id', $v->id)->update([
                'applies_from' => Carbon::parse($v->published_at)->addDay()->toDateString(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('form_versions', function (Blueprint $table) {
            $table->dropColumn(['cycle', 'subject_level', 'applies_from', 'applies_to_current_period']);
        });
        Schema::table('forms', function (Blueprint $table) {
            $table->dropColumn(['requires_sign_off', 'filler']);
        });
    }
};
