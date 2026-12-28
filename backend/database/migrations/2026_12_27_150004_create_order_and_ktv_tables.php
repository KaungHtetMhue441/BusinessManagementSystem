<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ktv_rooms', function (Blueprint $table) {
            $table->id();
            $table->string('name', 50)->unique();
            $table->decimal('hourly_rate', 15, 2);
            $table->string('status', 20)->default('available');
            $table->timestamps();
        });

        Schema::create('companions', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('phone', 30)->nullable();
            $table->decimal('hourly_rate', 15, 2);
            $table->string('status', 20)->default('active')->index();
            $table->timestamps();
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30)->unique();
            $table->string('business_area', 20);
            $table->string('order_type', 20);
            $table->foreignId('customer_id')->nullable()->constrained();
            $table->string('table_label', 30)->nullable();
            $table->string('status', 20)->default('open');
            $table->string('payment_status', 20)->default('unpaid');
            $table->decimal('subtotal', 15, 2)->default(0);
            $table->decimal('discount', 15, 2)->default(0);
            $table->decimal('surcharge', 15, 2)->default(0);
            $table->decimal('total', 15, 2)->default(0);
            $table->decimal('paid_amount', 15, 2)->default(0);
            $table->decimal('credit_amount', 15, 2)->default(0);
            $table->uuid('idempotency_key')->unique();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
            $table->index(['business_area', 'created_at']);
            $table->index(['customer_id', 'status']);
        });

        Schema::create('ktv_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->unique()->constrained();
            $table->string('status', 20)->default('open')->index();
            $table->timestamp('started_at');
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();
        });

        Schema::create('ktv_session_rooms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ktv_session_id')->constrained();
            $table->foreignId('ktv_room_id')->constrained();
            $table->decimal('hourly_rate', 15, 2);
            $table->timestamp('started_at');
            $table->timestamp('ended_at')->nullable();
            $table->unsignedInteger('billed_minutes')->nullable();
            $table->unsignedBigInteger('open_room_id')->nullable()->virtualAs('CASE WHEN ended_at IS NULL THEN ktv_room_id END')->unique();
            $table->unsignedBigInteger('open_session_id')->nullable()->virtualAs('CASE WHEN ended_at IS NULL THEN ktv_session_id END')->unique();
            $table->timestamps();
        });

        Schema::create('ktv_companion_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ktv_session_id')->constrained();
            $table->foreignId('companion_id')->constrained();
            $table->decimal('hours', 6, 2);
            $table->decimal('hourly_rate', 15, 2);
            $table->decimal('amount', 15, 2);
            $table->foreignId('entered_by')->constrained('users');
            $table->timestamp('voided_at')->nullable();
            $table->timestamps();
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained();
            $table->foreignId('product_id')->nullable()->constrained();
            $table->string('line_type', 20);
            $table->string('description');
            $table->foreignId('unit_id')->nullable()->constrained();
            $table->decimal('factor', 15, 3)->default(1);
            $table->decimal('quantity', 15, 3);
            $table->decimal('unit_price', 15, 2);
            $table->decimal('unit_cost', 15, 4)->nullable();
            $table->decimal('line_total', 15, 2);
            $table->foreignId('ktv_session_room_id')->nullable()->constrained();
            $table->foreignId('ktv_companion_entry_id')->nullable()->constrained();
            $table->timestamp('voided_at')->nullable();
            $table->unsignedBigInteger('active_session_room_id')->nullable()
                ->virtualAs("CASE WHEN line_type = 'room_charge' AND voided_at IS NULL THEN ktv_session_room_id END")->unique();
            $table->unsignedBigInteger('active_companion_entry_id')->nullable()
                ->virtualAs("CASE WHEN line_type = 'companion' AND voided_at IS NULL THEN ktv_companion_entry_id END")->unique();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('ktv_companion_entries');
        Schema::dropIfExists('ktv_session_rooms');
        Schema::dropIfExists('ktv_sessions');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('companions');
        Schema::dropIfExists('ktv_rooms');
    }
};
