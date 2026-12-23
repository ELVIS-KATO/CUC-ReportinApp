<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** D40: announcements go to an audience resolved from current postings; edit, hide and delete. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('announcements', function (Blueprint $table) {
            $table->string('audience_kind', 16)->default('everyone')->after('audience');
            $table->timestamp('edited_at')->nullable()->after('published_at');
            $table->foreignId('edited_by')->nullable()->after('edited_at')->constrained('users');
            $table->timestamp('hidden_at')->nullable()->after('edited_by');
            $table->foreignId('hidden_by')->nullable()->after('hidden_at')->constrained('users');
        });

        $officers = ['executive_secretary', 'executive_treasurer', 'president'];
        foreach (DB::table('announcements')->get(['id', 'audience']) as $row) {
            $audience = json_decode((string) $row->audience, true);
            $kind = 'legacy';
            if (! is_array($audience) || array_filter($audience) === []) {
                $kind = 'everyone';
            } elseif (array_keys(array_filter($audience)) === ['roles']) {
                $roles = $audience['roles'];
                sort($roles);
                if ($roles === $officers) {
                    $kind = 'officers';
                }
            }
            DB::table('announcements')->where('id', $row->id)->update(['audience_kind' => $kind]);
        }
    }

    public function down(): void
    {
        Schema::table('announcements', function (Blueprint $table) {
            $table->dropConstrainedForeignId('edited_by');
            $table->dropConstrainedForeignId('hidden_by');
            $table->dropColumn(['audience_kind', 'edited_at', 'hidden_at']);
        });
    }
};
