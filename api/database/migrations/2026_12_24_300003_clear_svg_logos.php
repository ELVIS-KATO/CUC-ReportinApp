<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Review S9: a logo uploaded as SVG before phase 2 is never shown again (stored-XSS risk on the
 * public disk), so the file is deleted and `conferences.logo_path` cleared; prints and the app use
 * the bundled logo until a PNG, JPEG or WebP is uploaded. Data only, frozen (no app code): updates
 * rows, never removes one; soft-deleted conferences included.
 */
return new class extends Migration
{
    public function up(): void
    {
        $rows = DB::table('conferences')->whereNotNull('logo_path')->get(['id', 'logo_path']);
        foreach ($rows as $row) {
            if (! str_ends_with(strtolower((string) $row->logo_path), '.svg')) {
                continue;
            }
            DB::table('conferences')->where('id', $row->id)->update(['logo_path' => null]);
            Storage::disk('public')->delete((string) $row->logo_path);
        }
    }

    /** No-op: the SVG files are gone and must not be served again. */
    public function down(): void {}
};
