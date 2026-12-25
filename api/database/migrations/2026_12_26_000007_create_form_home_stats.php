<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * D41, L149, L158 (phase 5, M7): the figures of a form shown on its owner's Home, kept outside the
 * version like `form_audiences`. Filled from the builder only; nothing is seeded until the owner
 * confirms the proposal.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('form_home_stats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conference_id')->constrained();
            $table->foreignId('form_id')->constrained();
            $table->string('field_key', 191);
            $table->string('kind', 16);
            $table->json('label');
            $table->string('total', 8);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->softDeletes();
            $table->index(['form_id', 'active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('form_home_stats');
    }
};
