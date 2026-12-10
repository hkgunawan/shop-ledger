<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The expiry date printed on seed and farm chemicals, kept per delivery:
 * on the purchase line, and on the stock movement it booked (also for
 * opening stock), so the expiry report can work out what is still on the
 * shelf.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_items', function (Blueprint $table) {
            $table->date('expires_on')->nullable()->after('line_total');
        });

        Schema::table('stock_movements', function (Blueprint $table) {
            $table->date('expires_on')->nullable()->after('average_cost_after');
        });
    }

    public function down(): void
    {
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->dropColumn('expires_on');
        });

        Schema::table('purchase_items', function (Blueprint $table) {
            $table->dropColumn('expires_on');
        });
    }
};
