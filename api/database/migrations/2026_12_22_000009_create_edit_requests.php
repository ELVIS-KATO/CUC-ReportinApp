<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** D35: "Ask to edit" after the window; the IT admin grants for a set time or refuses. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('edit_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conference_id')->constrained();
            $table->foreignId('submission_id')->constrained();
            $table->foreignId('requested_by')->constrained('users');
            $table->text('reason');
            $table->string('status', 12)->default('pending');
            $table->foreignId('decided_by')->nullable()->constrained('users');
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->unsignedSmallInteger('grant_hours')->nullable();
            $table->timestamp('grant_ends_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['submission_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('edit_requests');
    }
};
