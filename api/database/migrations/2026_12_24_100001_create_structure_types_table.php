<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 2B (D42, L20, L65): church and district types become a list the IT admin manages. Every
 * conference starts with the three church types phase 1 had in code, named from the paper
 * Development form; there are no district types. Frozen constants: this migration never reads
 * application code.
 */
return new class extends Migration
{
    private const CHURCH_TYPES = [
        ['key' => 'organised', 'name' => 'Organized church', 'sort' => 1],
        ['key' => 'company', 'name' => 'Company', 'sort' => 2],
        ['key' => 'branch', 'name' => 'Sabbath School branch', 'sort' => 3],
    ];

    public function up(): void
    {
        Schema::create('structure_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conference_id')->constrained();
            $table->string('level', 16);
            $table->string('key', 16);
            $table->string('name', 120);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->date('retired_on')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->unsignedTinyInteger('alive_key')->nullable()->storedAs('if(deleted_at is null, 1, null)');
            $table->unique(['conference_id', 'level', 'key', 'alive_key'], 'structure_types_unique');
        });

        $now = now();
        foreach (DB::table('conferences')->pluck('id') as $conferenceId) {
            foreach (self::CHURCH_TYPES as $type) {
                DB::table('structure_types')->insert([
                    'conference_id' => $conferenceId, 'level' => 'church', 'key' => $type['key'],
                    'name' => $type['name'], 'sort' => $type['sort'], 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('structure_types');
    }
};
