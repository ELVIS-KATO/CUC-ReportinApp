<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * D77: accounts flagged to change their password before D76 have no expiry recorded. They get the
 * same limit as a temporary password set now (`auth.temporary_password_hours`, 72), counted from
 * the moment this runs. Data only and non-destructive: no row is removed, `updated_at` is left as
 * it was, soft-deleted rows are included so a restored account is treated the same.
 */
return new class extends Migration
{
    public function up(): void
    {
        $until = now()->addHours((int) config('auth.temporary_password_hours', 72));

        DB::table('users')
            ->where('must_change_password', true)
            ->whereNull('password_temporary_until')
            ->update(['password_temporary_until' => $until]);
    }

    /**
     * No-op: the rows this filled cannot be told apart from expiries set later by the IT admin,
     * and putting null back would only re-open temporary passwords that D77 says must expire.
     */
    public function down(): void {}
};
