<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30)->unique();
            $table->string('direction', 3);
            $table->string('purpose', 20);
            $table->foreignId('order_id')->nullable()->constrained();
            $table->foreignId('customer_id')->nullable()->constrained();
            $table->foreignId('purchase_id')->nullable()->constrained();
            $table->foreignId('payment_method_id')->constrained();
            $table->decimal('amount', 15, 2);
            $table->string('reference', 100)->nullable();
            $table->foreignId('reversal_of_id')->nullable()->unique()->constrained('payments');
            $table->uuid('idempotency_key')->unique();
            $table->foreignId('user_id')->constrained();
            $table->timestamp('paid_at')->index();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('debts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained();
            $table->foreignId('order_id')->unique()->constrained();
            $table->decimal('original_amount', 15, 2);
            $table->decimal('outstanding_amount', 15, 2);
            $table->string('status', 20)->default('open');
            $table->timestamps();
            $table->index(['customer_id', 'status']);
        });

        Schema::create('credit_approvals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained();
            $table->foreignId('customer_id')->constrained();
            $table->decimal('amount', 15, 2);
            $table->decimal('credit_limit_at_request', 15, 2);
            $table->decimal('balance_at_request', 15, 2);
            $table->string('status', 20)->default('pending')->index();
            $table->foreignId('requested_by')->constrained('users');
            $table->foreignId('decided_by')->nullable()->constrained('users');
            $table->timestamp('decided_at')->nullable();
            $table->unsignedBigInteger('pending_order_id')->nullable()
                ->virtualAs("CASE WHEN status = 'pending' THEN order_id END")->unique();
            $table->timestamps();
        });

        Schema::create('debt_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('debt_id')->constrained();
            $table->foreignId('customer_id')->constrained();
            $table->foreignId('payment_id')->nullable()->constrained();
            $table->string('type', 20);
            $table->decimal('amount', 15, 2);
            $table->decimal('balance_after', 15, 2);
            $table->foreignId('user_id')->constrained();
            $table->unsignedBigInteger('charge_debt_id')->nullable()
                ->virtualAs("CASE WHEN type = 'charge' THEN debt_id END")->unique();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['payment_id', 'debt_id', 'type']);
            $table->index(['customer_id', 'created_at']);
        });

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained();
            $table->string('type', 20);
            $table->decimal('quantity', 15, 3);
            $table->decimal('unit_cost', 15, 4);
            $table->decimal('total_cost', 15, 2);
            $table->decimal('quantity_after', 15, 3);
            $table->decimal('average_cost_after', 15, 4);
            $table->foreignId('purchase_item_id')->nullable()->constrained();
            $table->foreignId('order_item_id')->nullable()->constrained();
            $table->foreignId('stock_usage_item_id')->nullable()->constrained();
            $table->foreignId('stock_adjustment_item_id')->nullable()->constrained();
            $table->foreignId('user_id')->constrained();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['purchase_item_id', 'type']);
            $table->unique(['order_item_id', 'type']);
            $table->unique(['stock_usage_item_id', 'type']);
            $table->unique(['stock_adjustment_item_id', 'type'], 'stock_movements_adjustment_type_unique');
            $table->index(['product_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('debt_transactions');
        Schema::dropIfExists('credit_approvals');
        Schema::dropIfExists('debts');
        Schema::dropIfExists('payments');
    }
};
