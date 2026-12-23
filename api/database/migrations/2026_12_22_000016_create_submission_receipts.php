<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * D64, D74, D75: each receiving unit marks a report received for itself (or it is marked when a
 * member of the unit first opens it), so one unit's receipt never hides it from another's inbox.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('submission_receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conference_id')->constrained();
            $table->foreignId('submission_id')->constrained();
            $table->foreignId('department_id')->constrained();
            $table->foreignId('received_by')->nullable()->constrained('users');
            $table->timestamp('received_at');
            $table->string('source', 8)->default('manual');
            $table->timestamps();
            $table->softDeletes();
            $table->unsignedTinyInteger('alive_key')->nullable()->storedAs('if(deleted_at is null, 1, null)');
            $table->unique(['submission_id', 'department_id', 'alive_key'], 'submission_receipts_unique');
        });

        $received = DB::table('submissions')->join('forms', 'forms.id', '=', 'submissions.form_id')
            ->whereNotNull('submissions.received_at')->whereNotNull('forms.department_id')
            ->get(['submissions.id', 'submissions.conference_id', 'submissions.received_at', 'submissions.received_by', 'forms.department_id']);
        foreach ($received as $row) {
            DB::table('submission_receipts')->insert([
                'conference_id' => $row->conference_id, 'submission_id' => $row->id, 'department_id' => $row->department_id,
                'received_by' => $row->received_by, 'received_at' => $row->received_at, 'source' => 'manual',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('submission_receipts');
    }
};
