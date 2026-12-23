<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * D67: each delegation names the officer who asked for it. Nullable because grants made before
 * phase 1 never recorded it; the API requires it for every new grant.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('delegations', function (Blueprint $table) {
            $table->foreignId('requested_by')->nullable()->after('granted_by')->constrained('users');
        });
    }

    public function down(): void
    {
        Schema::table('delegations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('requested_by');
        });
    }
};
