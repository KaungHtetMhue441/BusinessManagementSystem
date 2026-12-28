<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('restaurant_tables', function (Blueprint $table) {
            $table->id();
            $table->string('label', 30)->unique();
            $table->unsignedSmallInteger('seats')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('restaurant_table_id')->nullable()->after('table_label')->constrained();
            // One open order per table, enforced by the database.
            $table->unsignedBigInteger('open_table_id')->nullable()
                ->virtualAs("CASE WHEN status = 'open' AND restaurant_table_id IS NOT NULL THEN restaurant_table_id END")
                ->unique();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropUnique(['open_table_id']);
            $table->dropColumn('open_table_id');
            $table->dropConstrainedForeignId('restaurant_table_id');
        });
        Schema::dropIfExists('restaurant_tables');
    }
};
