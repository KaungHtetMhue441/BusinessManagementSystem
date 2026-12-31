<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->timestamp('completed_at')->nullable()->after('status');
            $table->timestamp('voided_at')->nullable()->after('completed_at');
            $table->index('completed_at');
            $table->index('voided_at');
        });

        DB::table('orders')->where('status', 'completed')->whereNull('completed_at')->update([
            'completed_at' => DB::raw('updated_at'),
        ]);
        DB::table('orders')->where('status', 'voided')->whereNull('completed_at')->update([
            'completed_at' => DB::raw('created_at'),
            'voided_at' => DB::raw('updated_at'),
        ]);
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['completed_at']);
            $table->dropIndex(['voided_at']);
            $table->dropColumn(['completed_at', 'voided_at']);
        });
    }
};
