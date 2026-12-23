<?php

use Database\Seeders\ReportingPolicySeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * D33, D34, D35: send gates, due dates, reminders and the edit window are effective-dated settings
 * per cycle with optional per-form overrides. A change applies from the next period only. Starting
 * rows: today's values (copied from settings and forms.due_rule) and the quarterly change to
 * "after the period ends" from Q1 2027.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reporting_policies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conference_id')->constrained();
            $table->string('scope', 8);
            $table->string('cycle', 16)->nullable();
            $table->foreignId('form_id')->nullable()->constrained();
            $table->string('key', 48);
            $table->json('value');
            $table->date('effective_from');
            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->string('note', 255)->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->unsignedTinyInteger('alive_key')->nullable()->storedAs('if(deleted_at is null, 1, null)');
            $table->unique(['conference_id', 'scope', 'cycle', 'form_id', 'key', 'effective_from', 'alive_key'], 'reporting_policies_unique');
        });

        (new ReportingPolicySeeder)->run();
    }

    public function down(): void
    {
        Schema::dropIfExists('reporting_policies');
    }
};
