<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * D27: a form's owner and recipients are "a department or an officer's office". The three offices
 * become department rows of kind `office`, so one FK covers both. Names are editable (rule 10).
 */
return new class extends Migration
{
    public const OFFICES = [
        'president' => "President's Office",
        'executive_secretary' => "Executive Secretary's Office",
        'executive_treasurer' => "Executive Treasurer's Office",
    ];

    public function up(): void
    {
        Schema::table('departments', function (Blueprint $table) {
            $table->string('kind', 16)->default('department')->after('name');
        });

        foreach (DB::table('conferences')->pluck('id') as $conferenceId) {
            $sort = 100;
            foreach (self::OFFICES as $key => $name) {
                $exists = DB::table('departments')->where('conference_id', $conferenceId)->where('key', $key)->whereNull('deleted_at')->exists();
                if (! $exists) {
                    DB::table('departments')->insert([
                        'conference_id' => $conferenceId, 'key' => $key, 'name' => $name, 'kind' => 'office',
                        'sort' => ++$sort, 'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        DB::table('departments')->where('kind', 'office')->delete();
        Schema::table('departments', function (Blueprint $table) {
            $table->dropColumn('kind');
        });
    }
};
