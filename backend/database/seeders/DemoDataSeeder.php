<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\Category;
use App\Models\Companion;
use App\Models\CreditApproval;
use App\Models\Customer;
use App\Models\KtvRoom;
use App\Models\Order;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\RestaurantTable;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Services\CheckoutService;
use App\Services\DebtService;
use App\Services\KtvService;
use App\Services\OrderService;
use App\Services\PaymentService;
use App\Services\PurchaseService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Realistic demo data for showing the client. Everything goes through the
 * real services so ledgers (stock, debts, payments, audit) stay consistent.
 * Safe to re-run: it stops if products already exist.
 */
class DemoDataSeeder extends Seeder
{
    private User $admin;

    /** @var array<string, Product> */
    private array $p = [];

    /** @var array<string, Unit> */
    private array $u = [];

    private PaymentMethod $cash;

    private PaymentMethod $qr;

    private PaymentMethod $card;

    public function run(): void
    {
        if (Order::count() > 0) {
            $this->command->warn('Demo data already seeded (orders exist). Skipping.');

            return;
        }

        $this->admin = User::role(Role::SuperAdmin)->orderBy('id')->firstOrFail();
        $this->cash = PaymentMethod::where('name', 'Cash')->firstOrFail();
        $this->qr = PaymentMethod::where('name', 'QR payment')->firstOrFail();
        $this->card = PaymentMethod::where('name', 'Card')->firstOrFail();
        $this->u = Unit::pluck('id', 'name')->map(fn ($id) => Unit::find($id))->all();

        $this->catalog();
        $this->suppliersAndPurchases();
        $customers = $this->customers();
        $this->floor();
        $this->sales($customers);
        $this->staff();
    }

    private function catalog(): void
    {
        if (Product::where('sku', 'BV-001')->exists()) {
            $this->p = Product::pluck('id', 'name')->map(fn ($id) => Product::find($id))->all();

            return;
        }

        $cat = fn (string $name, string $area) => Category::firstOrCreate(['name' => $name], ['business_area' => $area]);
        $drinks = $cat('Beverages', 'grocery');
        $snacks = $cat('Snacks & Staples', 'grocery');
        $kitchen = $cat('Kitchen', 'restaurant');
        $bar = $cat('Bar & KTV', 'ktv');

        $make = function (array $data, ?array $pack = null): Product {
            $product = Product::firstOrCreate(['name' => $data['name']], $data);
            $this->p[$product->name] = $product;

            if ($pack) {
                $product->units()->create([
                    'unit_id' => $this->u[$pack[0]]->id,
                    'factor' => $pack[1],
                    'selling_price' => $pack[2] ?? null,
                ]);
            }

            return $product;
        };

        $goods = function (string $name, string $sku, string $barcode, string $unit, string $price, Category $cat) {
            return ['category_id' => $cat->id, 'base_unit_id' => $this->u[$unit]->id, 'sku' => $sku, 'barcode' => $barcode, 'name' => $name, 'type' => 'goods', 'track_stock' => true, 'selling_price' => $price];
        };

        $make($goods('Coca-Cola 330ml', 'BV-001', '9550001001', 'can', '3.50', $drinks), ['case', '24']);
        $make($goods('Sprite 330ml', 'BV-002', '9550001002', 'can', '3.50', $drinks), ['case', '24']);
        $make($goods('Mineral Water 600ml', 'BV-003', '9550001003', 'bottle', '2.00', $drinks), ['pack', '12']);
        $make($goods('Tiger Beer 320ml', 'BV-004', '9550001004', 'can', '12.00', $bar), ['case', '24']);
        $make($goods('Carlsberg 320ml', 'BV-005', '9550001005', 'can', '12.50', $bar), ['case', '24']);
        $make($goods('Nescafe 3-in-1 20s', 'GR-001', '9550002001', 'pack', '15.00', $snacks), ['box', '6']);
        $make($goods('Lays Chips 150g', 'GR-002', '9550002002', 'pack', '5.50', $snacks));
        $make($goods('Local Rice 5kg', 'GR-003', '9550002003', 'pack', '38.00', $snacks));
        $make($goods('Eggs (tray of 30)', 'GR-004', '9550002004', 'pack', '14.00', $snacks));
        $make($goods('Fresh Apples', 'GR-005', '9550002005', 'kilogram', '12.90', $snacks));
        $make($goods('Cooking Oil 2L', 'GR-006', '9550002006', 'bottle', '18.50', $snacks));
        $make(['category_id' => $kitchen->id, 'base_unit_id' => $this->u['kilogram']->id, 'sku' => 'RM-001', 'name' => 'Chicken (raw)', 'type' => 'raw_material', 'track_stock' => true, 'selling_price' => '0.00']);
        $make(['category_id' => $kitchen->id, 'base_unit_id' => $this->u['kilogram']->id, 'sku' => 'RM-002', 'name' => 'Jasmine Rice (raw)', 'type' => 'raw_material', 'track_stock' => true, 'selling_price' => '0.00']);

        $menu = fn (string $name, string $sku, string $price) => $make(['category_id' => $kitchen->id, 'base_unit_id' => $this->u['piece']->id, 'sku' => $sku, 'name' => $name, 'type' => 'menu_item', 'track_stock' => false, 'selling_price' => $price]);
        $menu('Nasi Lemak', 'MN-001', '6.00');
        $menu('Fried Rice', 'MN-002', '9.00');
        $menu('Tom Yum Soup', 'MN-003', '15.00');
        $menu('Grilled Chicken Chop', 'MN-004', '18.00');
        $menu('Iced Lemon Tea', 'MN-005', '4.00');
        $menu('Tomyum Fried Noodle', 'MN-006', '11.00');
    }

    private function suppliersAndPurchases(): void
    {
        $abc = Supplier::firstOrCreate(['name' => 'ABC Beverage Supply'], ['phone' => '03-7788 9900', 'address' => 'Shah Alam, Selangor']);
        $fresh = Supplier::firstOrCreate(['name' => 'Fresh Food Distributors'], ['phone' => '03-5566 1122', 'address' => 'Petaling Jaya']);

        if ($abc->purchases()->exists()) {
            return;
        }
        $purchases = app(PurchaseService::class);
        $payments = app(PaymentService::class);

        $po1 = $purchases->saveDraft($this->admin, [
            'supplier_id' => $abc->id, 'note' => 'Weekly drinks restock',
            'items' => [
                ['product_id' => $this->p['Coca-Cola 330ml']->id, 'unit_id' => $this->u['case']->id, 'quantity' => '5', 'unit_cost' => '48.00'],
                ['product_id' => $this->p['Sprite 330ml']->id, 'unit_id' => $this->u['case']->id, 'quantity' => '3', 'unit_cost' => '48.00'],
                ['product_id' => $this->p['Mineral Water 600ml']->id, 'unit_id' => $this->u['pack']->id, 'quantity' => '10', 'unit_cost' => '9.00'],
                ['product_id' => $this->p['Tiger Beer 320ml']->id, 'unit_id' => $this->u['case']->id, 'quantity' => '4', 'unit_cost' => '216.00'],
                ['product_id' => $this->p['Carlsberg 320ml']->id, 'unit_id' => $this->u['case']->id, 'quantity' => '2', 'unit_cost' => '228.00'],
            ],
        ]);
        $purchases->receive($this->admin, $po1);
        $po1->forceFill(['created_at' => now()->subDays(6)])->save();

        $po2 = $purchases->saveDraft($this->admin, [
            'supplier_id' => $fresh->id,
            'items' => [
                ['product_id' => $this->p['Nescafe 3-in-1 20s']->id, 'unit_id' => $this->u['box']->id, 'quantity' => '2', 'unit_cost' => '66.00'],
                ['product_id' => $this->p['Lays Chips 150g']->id, 'unit_id' => $this->u['pack']->id, 'quantity' => '20', 'unit_cost' => '3.80'],
                ['product_id' => $this->p['Local Rice 5kg']->id, 'unit_id' => $this->u['pack']->id, 'quantity' => '8', 'unit_cost' => '30.00'],
                ['product_id' => $this->p['Eggs (tray of 30)']->id, 'unit_id' => $this->u['pack']->id, 'quantity' => '10', 'unit_cost' => '10.50'],
                ['product_id' => $this->p['Fresh Apples']->id, 'unit_id' => $this->u['kilogram']->id, 'quantity' => '15', 'unit_cost' => '8.50'],
                ['product_id' => $this->p['Cooking Oil 2L']->id, 'unit_id' => $this->u['bottle']->id, 'quantity' => '12', 'unit_cost' => '14.00'],
                ['product_id' => $this->p['Chicken (raw)']->id, 'unit_id' => $this->u['kilogram']->id, 'quantity' => '25', 'unit_cost' => '9.20'],
                ['product_id' => $this->p['Jasmine Rice (raw)']->id, 'unit_id' => $this->u['kilogram']->id, 'quantity' => '50', 'unit_cost' => '4.80'],
            ],
        ]);
        $purchases->receive($this->admin, $po2);
        $po2->forceFill(['created_at' => now()->subDays(2)])->save();

        $pay = $payments->paySupplier($this->admin, $po1, [
            'payment_method_id' => $this->card->id, 'amount' => '1000.00', 'idempotency_key' => (string) Str::uuid(),
        ]);
        DB::table('payments')->where('id', $pay->id)->update(['paid_at' => now()->subDays(4)]);
    }

    /**
     * @return array<string, Customer>
     */
    private function customers(): array
    {
        $customers = [
            'regular' => Customer::firstOrCreate(['code' => 'C-001'], ['name' => 'Aunty Kim', 'phone' => '012-345 6789', 'credit_limit' => '500.00']),
            'shop' => Customer::firstOrCreate(['code' => 'C-002'], ['name' => 'Kedai Runcit Ah Seng', 'phone' => '016-777 8888', 'credit_limit' => '2000.00']),
            'hawker' => Customer::firstOrCreate(['code' => 'C-003'], ['name' => 'Stall 12 Food Court', 'phone' => '019-222 3344', 'credit_limit' => '300.00']),
            'member' => Customer::firstOrCreate(['code' => 'C-004'], ['name' => 'Mr. Raju', 'phone' => '011-5555 6677', 'credit_limit' => '150.00']),
            'vip' => Customer::firstOrCreate(['code' => 'C-005'], ['name' => 'Tan Brothers Trading', 'phone' => '03-3344 5566', 'credit_limit' => '5000.00']),
        ];

        $debts = app(DebtService::class);

        if (! $customers['shop']->debts()->exists()) {
            $old1 = $debts->addOpeningBalance($this->admin, $customers['shop'], '850.00', 'Balance carried from old ledger');
            DB::table('debts')->where('id', $old1->id)->update(['created_at' => now()->subDays(45)]);
            DB::table('debt_transactions')->where('debt_id', $old1->id)->update(['created_at' => now()->subDays(45)]);
            $repay = $debts->repay($this->admin, $customers['shop'], [
                'amount' => '300.00', 'payment_method_id' => $this->cash->id, 'idempotency_key' => (string) Str::uuid(),
            ]);
            DB::table('payments')->where('id', $repay->id)->update(['paid_at' => now()->subDays(10)]);
            DB::table('debt_transactions')->where('payment_id', $repay->id)->update(['created_at' => now()->subDays(10)]);
        }

        if (! $customers['hawker']->debts()->exists()) {
            $old2 = $debts->addOpeningBalance($this->admin, $customers['hawker'], '220.00', 'Old balance');
            DB::table('debts')->where('id', $old2->id)->update(['created_at' => now()->subDays(75)]);
        }

        return $customers;
    }

    private function floor(): void
    {
        foreach ([['T-1', 2], ['T-2', 4], ['T-3', 4], ['T-4', 6], ['VIP-Table', 10]] as [$label, $seats]) {
            RestaurantTable::firstOrCreate(['label' => $label], ['seats' => $seats]);
        }

        foreach ([['VIP-1', '80.00'], ['VIP-2', '80.00'], ['VIP-3', '60.00'], ['STD-1', '40.00'], ['STD-2', '40.00'], ['STD-3', '35.00']] as [$name, $rate]) {
            KtvRoom::firstOrCreate(['name' => $name], ['hourly_rate' => $rate]);
        }
        KtvRoom::where('name', 'STD-3')->update(['status' => 'maintenance']);

        foreach ([['Susi', '30.00'], ['May', '30.00'], ['Aye', '25.00'], ['Lin', '25.00']] as [$name, $rate]) {
            Companion::firstOrCreate(['name' => $name], ['hourly_rate' => $rate]);
        }
    }

    /**
     * @param  array<string, Customer>  $customers
     */
    private function sales(array $customers): void
    {
        $orders = app(OrderService::class);
        $checkout = app(CheckoutService::class);
        $ktv = app(KtvService::class);

        $sale = function (array $lines, array $extra = []) use ($orders) {
            return $orders->save($this->admin, [
                'business_area' => 'grocery', 'order_type' => 'retail', 'idempotency_key' => (string) Str::uuid(),
                'items' => $lines, ...$extra,
            ]);
        };

        $line = fn (string $product, string $qty, ?Unit $unit = null) => [
            'product_id' => $this->p[$product]->id, 'unit_id' => ($unit ?? $this->p[$product]->baseUnit)->id, 'quantity' => $qty,
        ];

        // Recent completed grocery sales — spread across the week for the reports.
        $history = [
            [-7, [$line('Local Rice 5kg', '1'), $line('Cooking Oil 2L', '1')], $this->cash],
            [-5, [$line('Nescafe 3-in-1 20s', '2'), $line('Lays Chips 150g', '4')], $this->qr],
            [-3, [$line('Coca-Cola 330ml', '6'), $line('Eggs (tray of 30)', '1'), $line('Fresh Apples', '1.250')], $this->cash],
            [-1, [$line('Carlsberg 320ml', '4'), $line('Lays Chips 150g', '3')], $this->card],
        ];

        foreach ($history as [$daysAgo, $lines, $method]) {
            $order = $sale($lines);
            $checkout->complete($this->admin, $order, [['payment_method_id' => $method->id, 'amount' => $order->total]], '0');
            $at = now()->subDays(abs($daysAgo))->setHour(14)->setMinute(20);
            $order->forceFill(['created_at' => $at])->save();
            DB::table('payments')->where('order_id', $order->id)->update(['paid_at' => $at]);
        }

        // Today's sales.
        $today = [
            [$line('Mineral Water 600ml', '3'), $line('Coca-Cola 330ml', '2'), $this->cash, '09'],
            [$line('Fresh Apples', '0.850'), $line('Eggs (tray of 30)', '1'), $this->qr, '10'],
            [$line('Tiger Beer 320ml', '6'), $line('Sprite 330ml', '4'), $this->cash, '11'],
        ];

        foreach ($today as [$lineA, $lineB, $method, $hour]) {
            $order = $sale([$lineA, $lineB]);
            $checkout->complete($this->admin, $order, [['payment_method_id' => $method->id, 'amount' => $order->total]], '0');
            $order->forceFill(['created_at' => now()->setHour((int) $hour)->setMinute(40)])->save();
            DB::table('payments')->where('order_id', $order->id)->update(['paid_at' => now()->setHour((int) $hour)->setMinute(40)]);
        }

        // A voided order so reports show the void column.
        $mistake = $sale([$line('Local Rice 5kg', '1')]);
        $checkout->complete($this->admin, $mistake, [['payment_method_id' => $this->cash->id, 'amount' => $mistake->total]], '0');
        $checkout->void($this->admin, $mistake, 'Wrong product scanned');

        // A credit sale inside the limit, partly repaid already.
        $credit = $sale([$line('Tiger Beer 320ml', '10'), $line('Nescafe 3-in-1 20s', '2')], ['customer_id' => $customers['shop']->id]);
        $checkout->complete($this->admin, $credit, [['payment_method_id' => $this->cash->id, 'amount' => '50.00']], '100.00');

        // An open dine-in order still on a table (waiter is about to take payment).
        $table = RestaurantTable::where('label', 'T-2')->firstOrFail();
        $orders->save($this->admin, [
            'business_area' => 'restaurant', 'order_type' => 'dine_in', 'restaurant_table_id' => $table->id,
            'idempotency_key' => (string) Str::uuid(),
            'items' => [$line('Nasi Lemak', '2'), $line('Iced Lemon Tea', '2'), $line('Fried Rice', '1')],
        ]);

        // A finished dine-in from yesterday.
        $table2 = RestaurantTable::where('label', 'T-3')->firstOrFail();
        $dinner = $orders->save($this->admin, [
            'business_area' => 'restaurant', 'order_type' => 'dine_in', 'restaurant_table_id' => $table2->id,
            'idempotency_key' => (string) Str::uuid(),
            'items' => [$line('Grilled Chicken Chop', '2'), $line('Tom Yum Soup', '1'), $line('Mineral Water 600ml', '2')],
        ]);
        $checkout->complete($this->admin, $dinner, [['payment_method_id' => $this->qr->id, 'amount' => $dinner->total]], '0');
        $at = now()->subDay()->setHour(20)->setMinute(5);
        $dinner->forceFill(['created_at' => $at])->save();
        DB::table('payments')->where('order_id', $dinner->id)->update(['paid_at' => $at]);

        // A closed KTV session from yesterday: 96 min in VIP-1 plus a companion, billed and paid.
        $room = KtvRoom::where('name', 'VIP-1')->firstOrFail();
        $session = $ktv->open($this->admin, ['ktv_room_id' => $room->id]);
        $susi = Companion::where('name', 'Susi')->firstOrFail();
        $ktv->addCompanion($this->admin, $session, $susi->id, '2');
        $session->rooms()->first()->forceFill(['started_at' => now()->subDay()->setHour(21)->setMinute(0)])->save();
        $ktvOrder = $ktv->close($session);
        $ktvOrder->items()->whereNull('voided_at')->update(['created_at' => $at]);
        $checkout->complete($this->admin, $ktvOrder, [['payment_method_id' => $this->card->id, 'amount' => $ktvOrder->total]], '0');
        $ktvOrder->forceFill(['created_at' => now()->subDay()->setHour(22)->setMinute(40)])->save();
        DB::table('payments')->where('order_id', $ktvOrder->id)->update(['paid_at' => now()->subDay()->setHour(22)->setMinute(40)]);

        // A live KTV session running right now.
        $live = $ktv->open($this->admin, ['ktv_room_id' => KtvRoom::where('name', 'VIP-2')->firstOrFail()->id]);
        $ktv->addCompanion($this->admin, $live, Companion::where('name', 'May')->firstOrFail()->id, '1');
        $orders->save($this->admin, [
            'business_area' => 'ktv', 'order_type' => 'ktv_session',
            'items' => [$line('Tiger Beer 320ml', '4'), $line('Lays Chips 150g', '2')],
        ], $live->order()->firstOrFail());

        // An open order asking for credit over the limit — pending approval for the demo.
        $big = $sale([$line('Local Rice 5kg', '3'), $line('Cooking Oil 2L', '2')], ['customer_id' => $customers['member']->id]);
        try {
            $checkout->complete($this->admin, $big, [], (string) $big->total);
        } catch (ValidationException) {
            // Expected — over the RM 150 limit.
        }
        CreditApproval::create([
            'order_id' => $big->id, 'customer_id' => $customers['member']->id, 'amount' => $big->total,
            'credit_limit_at_request' => $customers['member']->credit_limit,
            'balance_at_request' => $customers['member']->debt_balance,
            'status' => 'pending', 'requested_by' => $this->admin->id,
        ]);
    }

    private function staff(): void
    {
        $manager = User::create(['name' => 'Demo Manager', 'email' => 'manager@demo.test', 'password' => bcrypt('demo12345')]);
        $manager->assignRole(Role::Manager);
        $cashier = User::create(['name' => 'Demo Cashier', 'email' => 'cashier@demo.test', 'password' => bcrypt('demo12345')]);
        $cashier->assignRole(Role::Cashier);
    }
}
