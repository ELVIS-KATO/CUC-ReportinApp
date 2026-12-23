<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 2 (D43, L10, L11): one overlay table for every translation the IT admin saves: app labels,
 * terms (levels, roles, departments) and form labels. Never creates a form version.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('translations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conference_id')->constrained();
            $table->string('locale', 8);
            $table->string('namespace', 8);
            $table->string('form_key', 64)->nullable();
            $table->string('key', 191);
            $table->text('value');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->unsignedTinyInteger('alive_key')->nullable()->storedAs('if(deleted_at is null, 1, null)');
            // Generated-key pattern (phase 1): a NULL form_key must not let a row repeat.
            $table->string('scope_key', 64)->storedAs("coalesce(form_key, '')");
            $table->unique(['conference_id', 'locale', 'namespace', 'scope_key', 'key', 'alive_key'], 'translations_unique');
            $table->index(['conference_id', 'namespace', 'form_key'], 'translations_lookup_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('translations');
    }
};
