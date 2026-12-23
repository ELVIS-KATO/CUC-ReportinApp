<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** D26, D50: one row per changed field when a sent report is edited (who, when, old and new value). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('submission_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conference_id')->constrained();
            $table->foreignId('submission_id')->constrained();
            $table->foreignId('revision_id')->nullable()->constrained('submission_revisions');
            $table->string('field_path', 255);
            $table->json('old_value')->nullable();
            $table->json('new_value')->nullable();
            $table->foreignId('user_id')->constrained();
            $table->string('reason', 16);
            $table->timestamps();
            $table->softDeletes();
            $table->index(['submission_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('submission_changes');
    }
};
