<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->timestamps();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->string('sku', 50)->nullable()->unique();
            $table->string('unit', 20)->default('pcs');
            $table->text('description')->nullable();
            // Prices are whole rupiah.
            $table->unsignedBigInteger('retail_price');
            $table->unsignedBigInteger('trader_price');
            $table->unsignedBigInteger('credit_price');
            // Stock and average cost are only ever changed by App\Services\Inventory,
            // which also writes a stock_movements row for every change.
            $table->integer('stock')->default(0);
            $table->decimal('average_cost', 15, 4)->default(0);
            $table->unsignedInteger('min_stock')->default(0);
            $table->string('image_path')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();

            $table->index('name');
        });

        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('phone', 30)->nullable();
            $table->string('address')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();

            $table->index('name');
        });

        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('phone', 30)->nullable();
            $table->string('address')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();

            $table->index('name');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('suppliers');
        Schema::dropIfExists('customers');
        Schema::dropIfExists('products');
        Schema::dropIfExists('categories');
    }
};
