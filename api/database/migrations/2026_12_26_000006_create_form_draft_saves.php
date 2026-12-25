<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * D45, L143 (phase 5, M6): drafts are mutable, so each builder save first appends the definition
 * it replaces. A draft's whole history is kept here; the audit log keeps only the changed paths.
 * Append-only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('form_draft_saves', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conference_id')->constrained();
            $table->foreignId('form_version_id')->constrained();
            $table->unsignedInteger('seq');
            $table->json('definition');
            $table->char('checksum', 64);
            $table->foreignId('saved_by')->nullable()->constrained('users');
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['form_version_id', 'seq']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('form_draft_saves');
    }
};
