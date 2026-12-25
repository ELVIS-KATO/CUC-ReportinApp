<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * D4, L142, L155 (phase 5, M3): a unit's request to the IT admin for a new form, a change, a
 * retirement or a ticks change. The requesting unit is, or becomes, the form's owner.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('form_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conference_id')->constrained();
            $table->string('kind', 12);
            $table->foreignId('form_id')->nullable()->constrained();
            $table->foreignId('unit_id')->constrained('departments');
            $table->string('title', 200);
            $table->text('details');
            $table->foreignId('requested_by')->constrained('users');
            $table->string('status', 12)->default('open');
            $table->foreignId('decided_by')->nullable()->constrained('users');
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 2000)->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['unit_id', 'status']);
            $table->index(['form_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('form_requests');
    }
};
