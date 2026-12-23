<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * D62, D69: a technical intervention opens ONE report, read-only, for a limited time, approved by the
 * report's recipient. Replaces the platform-owner support window, whose setting row is retired.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('interventions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conference_id')->constrained();
            $table->foreignId('submission_id')->constrained();
            $table->foreignId('requested_by')->constrained('users');
            $table->string('requester_kind', 12);
            $table->text('reason');
            $table->string('status', 12)->default('pending');
            $table->foreignId('decided_by')->nullable()->constrained('users');
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->unsignedSmallInteger('grant_hours')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['submission_id', 'status']);
        });

        DB::table('settings')->where('key', 'platform.support_access_until')->whereNull('deleted_at')
            ->update(['deleted_at' => now()]);
    }

    public function down(): void
    {
        Schema::dropIfExists('interventions');
        DB::table('settings')->where('key', 'platform.support_access_until')->whereNotNull('deleted_at')
            ->update(['deleted_at' => null]);
    }
};
