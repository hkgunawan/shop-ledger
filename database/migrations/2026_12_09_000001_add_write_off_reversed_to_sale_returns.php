<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Goods that come back after a debt was written off take back the
        // write-off. The customer never paid that part, so it is never paid
        // out in cash.
        Schema::table('sale_returns', function (Blueprint $table) {
            $table->unsignedBigInteger('write_off_reversed')->default(0)->after('offset_amount');
        });
    }

    public function down(): void
    {
        Schema::table('sale_returns', function (Blueprint $table) {
            $table->dropColumn('write_off_reversed');
        });
    }
};
