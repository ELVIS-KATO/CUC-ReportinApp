<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** D66: which answers_version each field write produced, so offline saves merge field by field. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('draft_field_edits', function (Blueprint $table) {
            $table->unsignedInteger('answers_version')->nullable()->after('field_path');
            $table->index(['submission_id', 'field_path']);
        });
    }

    public function down(): void
    {
        Schema::table('draft_field_edits', function (Blueprint $table) {
            $table->dropIndex(['submission_id', 'field_path']);
            $table->dropColumn('answers_version');
        });
    }
};
