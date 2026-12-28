<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchases', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30)->unique();
            $table->foreignId('supplier_id')->nullable()->constrained();
            $table->string('status', 20)->default('draft');
            $table->string('payment_status', 20)->default('unpaid');
            $table->decimal('total', 15, 2)->default(0);
            $table->decimal('paid_amount', 15, 2)->default(0);
            $table->timestamp('received_at')->nullable();
            $table->foreignId('received_by')->nullable()->constrained('users');
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
            $table->index(['status', 'received_at']);
        });

        Schema::create('purchase_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained();
            $table->foreignId('unit_id')->constrained();
            $table->decimal('factor', 15, 3)->default(1);
            $table->decimal('quantity', 15, 3);
            $table->decimal('unit_cost', 15, 4);
            $table->decimal('line_total', 15, 2);
            $table->timestamps();
        });

        Schema::create('product_price_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained();
            $table->string('price_type', 20);
            $table->foreignId('unit_id')->constrained();
            $table->decimal('price', 15, 4);
            $table->foreignId('purchase_item_id')->nullable()->unique()->constrained();
            $table->foreignId('changed_by')->constrained('users');
            $table->timestamp('effective_at');
            $table->timestamp('created_at')->useCurrent();
            $table->index(['product_id', 'price_type', 'effective_at'], 'price_history_lookup_index');
        });

        Schema::create('inventory_balances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->unique()->constrained();
            $table->decimal('quantity', 15, 3)->default(0);
            $table->decimal('average_cost', 15, 4)->default(0);
            $table->decimal('total_value', 15, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('stock_usages', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30)->unique();
            $table->string('business_area', 20);
            $table->foreignId('user_id')->constrained();
            $table->string('note')->nullable();
            $table->timestamps();
        });

        Schema::create('stock_usage_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_usage_id')->constrained();
            $table->foreignId('product_id')->constrained();
            $table->decimal('quantity', 15, 3);
            $table->timestamps();
        });

        Schema::create('stock_adjustments', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30)->unique();
            $table->string('reason');
            $table->foreignId('user_id')->constrained();
            $table->timestamps();
        });

        Schema::create('stock_adjustment_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_adjustment_id')->constrained();
            $table->foreignId('product_id')->constrained();
            $table->decimal('quantity_change', 15, 3);
            $table->decimal('unit_cost', 15, 4)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_adjustment_items');
        Schema::dropIfExists('stock_adjustments');
        Schema::dropIfExists('stock_usage_items');
        Schema::dropIfExists('stock_usages');
        Schema::dropIfExists('inventory_balances');
        Schema::dropIfExists('product_price_histories');
        Schema::dropIfExists('purchase_items');
        Schema::dropIfExists('purchases');
    }
};
