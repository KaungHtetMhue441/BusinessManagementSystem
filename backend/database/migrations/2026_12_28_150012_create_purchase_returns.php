<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchases', function (Blueprint $table) {
            $table->decimal('returned_total', 15, 2)->default(0);
        });

        Schema::create('purchase_returns', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30)->unique();
            $table->foreignId('purchase_id')->constrained();
            $table->string('reason');
            $table->decimal('total', 15, 2);
            $table->uuid('idempotency_key')->unique();
            $table->foreignId('user_id')->constrained();
            $table->timestamps();
        });

        Schema::create('purchase_return_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_return_id')->constrained();
            $table->foreignId('purchase_item_id')->constrained();
            $table->decimal('quantity', 15, 3);
            $table->decimal('line_total', 15, 2);
            $table->timestamps();
        });

        Schema::table('stock_movements', function (Blueprint $table) {
            $table->foreignId('purchase_return_item_id')->nullable()->constrained();
            $table->unique(['purchase_return_item_id', 'type'], 'stock_movements_return_type_unique');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE purchases ADD CONSTRAINT purchases_chk_returned CHECK (returned_total >= 0 AND paid_amount + returned_total <= total)');
            DB::statement('ALTER TABLE purchase_return_items ADD CONSTRAINT purchase_return_items_chk_quantity CHECK (quantity > 0)');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE purchases DROP CHECK purchases_chk_returned');
        }

        Schema::table('stock_movements', function (Blueprint $table) {
            $table->dropForeign(['purchase_return_item_id']);
            $table->dropUnique('stock_movements_return_type_unique');
            $table->dropColumn('purchase_return_item_id');
        });
        Schema::dropIfExists('purchase_return_items');
        Schema::dropIfExists('purchase_returns');
        Schema::table('purchases', function (Blueprint $table) {
            $table->dropColumn('returned_total');
        });
    }
};
