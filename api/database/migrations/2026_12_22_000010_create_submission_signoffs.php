<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** D3: the treasurer's and the pastor's confirmation of a treasury report. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('submission_signoffs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conference_id')->constrained();
            $table->foreignId('submission_id')->constrained();
            $table->string('side', 12);
            $table->foreignId('user_id')->constrained();
            $table->timestamp('signed_at');
            $table->timestamp('cleared_at')->nullable();
            $table->string('cleared_reason', 32)->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['submission_id', 'side']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('submission_signoffs');
    }
};
