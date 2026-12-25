<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * D27, D45, L141, L148 (phase 5, M5): the owner's decisions on a version in review, each bound to
 * the checksum of the definition decided on. Append-only: rows are never updated or deleted (the
 * model refuses it); `deleted_at` is there for the house rule only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('form_version_approvals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conference_id')->constrained();
            $table->foreignId('form_version_id')->constrained();
            $table->char('checksum', 64);
            $table->string('decision', 20);
            $table->boolean('applies_to_current_period')->default(false);
            $table->text('note')->nullable();
            $table->foreignId('decided_by')->constrained('users');
            $table->foreignId('decided_unit_id')->constrained('departments');
            $table->timestamp('decided_at');
            $table->timestamps();
            $table->softDeletes();
            $table->index(['form_version_id', 'decided_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('form_version_approvals');
    }
};
