<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Money in or out that is not a sale or a purchase: other income, rent,
        // wages, the owner putting money in or taking it home. Never edited or
        // deleted: a mistake is voided, with who did it and why.
        Schema::create('cash_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->date('occurred_on');
            $table->string('kind', 20);
            $table->unsignedBigInteger('amount');
            $table->string('description');
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('void_reason')->nullable();
            $table->timestamps();

            $table->index(['occurred_on', 'kind']);
        });

        // Every change of stock, so each product's stock can be traced line by line.
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->date('occurred_on');
            $table->string('type', 20);
            $table->integer('quantity');
            $table->decimal('unit_cost', 15, 4);
            $table->integer('stock_after');
            $table->decimal('average_cost_after', 15, 4);
            $table->nullableMorphs('reference');
            $table->string('notes')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['product_id', 'occurred_on']);
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->text('value')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('cash_entries');
    }
};
