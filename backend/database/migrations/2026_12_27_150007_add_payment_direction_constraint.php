<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Money comes in for orders and repayments and goes out for purchases. Refunds go either way.
     */
    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::statement(<<<'SQL'
            ALTER TABLE payments ADD CONSTRAINT payments_direction_matches_purpose CHECK (
                purpose = 'refund'
                OR (purpose IN ('order', 'debt_repayment') AND direction = 'in')
                OR (purpose = 'purchase' AND direction = 'out')
            )
            SQL);
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE payments DROP CHECK payments_direction_matches_purpose');
        }
    }
};
