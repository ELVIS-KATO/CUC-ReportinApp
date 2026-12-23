<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * D25, D61: self-registration stored the associate posting as `associate`, while every reader
 * expects `associate_pastor`. Data only and non-destructive: no row is removed, soft-deleted
 * rows are normalised too so history reads the same.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('postings')->where('position', 'associate')->update(['position' => 'associate_pastor']);
    }

    /** No-op: once normalised the legacy rows cannot be told apart, and `associate_pastor` is the only correct value. */
    public function down(): void {}
};
