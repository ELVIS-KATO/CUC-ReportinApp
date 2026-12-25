<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * D4 (phase 5, M4): the paper scans attached to a form request. A table of its own because
 * `attachments.submission_id` is NOT NULL. Files are stored privately with their SHA-256.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('form_request_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conference_id')->constrained();
            $table->foreignId('form_request_id')->constrained();
            $table->string('name', 255);
            $table->string('path', 500);
            $table->string('mime', 100);
            $table->unsignedInteger('size');
            $table->char('checksum', 64);
            $table->foreignId('uploaded_by')->constrained('users');
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('form_request_files');
    }
};
