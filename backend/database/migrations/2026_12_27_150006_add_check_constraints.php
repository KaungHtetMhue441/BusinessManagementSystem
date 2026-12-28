<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * SQLite (used by the test suite) cannot add constraints to existing tables.
     */
    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        foreach ($this->constraints() as $table => $checks) {
            foreach ($checks as $index => $expression) {
                DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$table}_chk_{$index} CHECK ({$expression})");
            }
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        foreach ($this->constraints() as $table => $checks) {
            foreach (array_keys($checks) as $index) {
                DB::statement("ALTER TABLE {$table} DROP CHECK {$table}_chk_{$index}");
            }
        }
    }

    /**
     * @return array<string, list<string>>
     */
    private function constraints(): array
    {
        return [
            'users' => ["status IN ('active', 'inactive', 'suspended')"],
            'customers' => ["status IN ('active', 'blocked')", 'credit_limit >= 0', 'debt_balance >= 0'],
            'categories' => ["business_area IN ('restaurant', 'ktv', 'grocery', 'shared')"],
            'products' => [
                "type IN ('goods', 'raw_material', 'menu_item')",
                "type <> 'menu_item' OR track_stock = 0",
                'selling_price >= 0',
            ],
            'product_units' => ['factor > 0', 'selling_price >= 0'],
            'purchases' => [
                "status IN ('draft', 'received', 'cancelled')",
                "payment_status IN ('unpaid', 'partial', 'paid')",
                'total >= 0',
                'paid_amount >= 0 AND paid_amount <= total',
            ],
            'purchase_items' => ['quantity > 0', 'factor > 0', 'unit_cost >= 0'],
            'product_price_histories' => ["price_type IN ('purchase', 'selling')", 'price >= 0'],
            'inventory_balances' => ['quantity >= 0', 'average_cost >= 0', 'total_value >= 0'],
            'stock_usages' => ["business_area IN ('restaurant', 'ktv', 'grocery')"],
            'stock_usage_items' => ['quantity > 0'],
            'stock_adjustment_items' => ['quantity_change <> 0'],
            'ktv_rooms' => ["status IN ('available', 'occupied', 'cleaning', 'maintenance')", 'hourly_rate >= 0'],
            'companions' => ["status IN ('active', 'inactive')", 'hourly_rate >= 0'],
            'orders' => [
                "business_area IN ('restaurant', 'ktv', 'grocery')",
                "order_type IN ('dine_in', 'takeaway', 'ktv_session', 'retail')",
                "status IN ('open', 'completed', 'voided', 'cancelled')",
                "payment_status IN ('unpaid', 'partial', 'paid', 'credit')",
                'subtotal >= 0 AND discount >= 0 AND surcharge >= 0 AND total >= 0',
                'paid_amount >= 0 AND credit_amount >= 0 AND paid_amount + credit_amount <= total',
                'credit_amount = 0 OR customer_id IS NOT NULL',
            ],
            'ktv_sessions' => ["status IN ('open', 'closed', 'cancelled')"],
            'ktv_companion_entries' => ['hours > 0', 'amount >= 0'],
            'order_items' => [
                "line_type IN ('product', 'room_charge', 'companion', 'fee', 'deduction')",
                'quantity > 0 AND factor > 0',
                "line_type <> 'product' OR product_id IS NOT NULL",
                "line_type <> 'room_charge' OR ktv_session_room_id IS NOT NULL",
                "line_type <> 'companion' OR ktv_companion_entry_id IS NOT NULL",
                "(line_type = 'deduction' AND line_total <= 0) OR (line_type <> 'deduction' AND line_total >= 0)",
            ],
            'payments' => [
                "direction IN ('in', 'out')",
                'amount > 0',
                "(purpose = 'order' AND order_id IS NOT NULL AND purchase_id IS NULL)"
                    ." OR (purpose = 'debt_repayment' AND customer_id IS NOT NULL AND order_id IS NULL AND purchase_id IS NULL)"
                    ." OR (purpose = 'purchase' AND purchase_id IS NOT NULL AND order_id IS NULL)"
                    ." OR (purpose = 'refund' AND reversal_of_id IS NOT NULL)",
            ],
            'debts' => [
                "status IN ('open', 'partial', 'paid', 'written_off')",
                'original_amount > 0',
                'outstanding_amount >= 0 AND outstanding_amount <= original_amount',
            ],
            'credit_approvals' => ["status IN ('pending', 'approved', 'rejected', 'used', 'expired')", 'amount > 0'],
            'debt_transactions' => ["type IN ('charge', 'repayment', 'adjustment', 'write_off', 'reversal')", 'amount <> 0'],
            'stock_movements' => [
                "type IN ('opening', 'purchase_receipt', 'purchase_return', 'sale', 'sale_return', 'manual_usage', 'adjustment')",
                'quantity <> 0 AND quantity_after >= 0',
                '(purchase_item_id IS NOT NULL) + (order_item_id IS NOT NULL) + (stock_usage_item_id IS NOT NULL) + (stock_adjustment_item_id IS NOT NULL) <= 1',
            ],
        ];
    }
};
