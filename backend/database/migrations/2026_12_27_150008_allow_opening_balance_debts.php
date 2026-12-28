<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Debts that existed before the system have no order.
     */
    public function up(): void
    {
        Schema::table('debts', function (Blueprint $table) {
            $table->unsignedBigInteger('order_id')->nullable()->change();
            $table->string('note')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('debts', function (Blueprint $table) {
            $table->dropColumn('note');
        });
    }
};
