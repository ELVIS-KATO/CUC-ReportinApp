<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Dashboard aggregates read metrics by form, field and row (`_totals` or per church), then a list
 * of districts and periods. Equality columns first, then the two IN/range columns, so the sums use
 * one index range instead of the single-column period_id index; deleted_at (the soft-delete scope)
 * and value_num last, so the sums are read from the index alone, without a row lookup each.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('metrics', function (Blueprint $table) {
            $table->index(
                ['conference_id', 'form_id', 'field_key', 'row_key', 'period_id', 'district_id', 'deleted_at', 'value_num'],
                'metrics_aggregate_index',
            );
        });
    }

    public function down(): void
    {
        Schema::table('metrics', function (Blueprint $table) {
            $table->dropIndex('metrics_aggregate_index');
        });
    }
};
