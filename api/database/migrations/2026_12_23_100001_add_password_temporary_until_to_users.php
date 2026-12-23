<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * D76: a password the IT admin sets is temporary and stops working after 72 hours unused.
 * `must_change_password` stays the flag; this column only carries the expiry. Existing rows keep
 * null (flagged before D76: no expiry).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('password_temporary_until')->nullable()->after('must_change_password');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('password_temporary_until');
        });
    }
};
