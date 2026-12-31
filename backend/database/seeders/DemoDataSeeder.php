<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\Category;
use App\Models\Companion;
use App\Models\Customer;
use App\Models\InventoryBalance;
use App\Models\KtvRoom;
use App\Models\Order;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\RestaurantTable;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Services\CheckoutService;
use App\Services\CreditApprovalService;
use App\Services\DebtService;
use App\Services\KtvService;
use App\Services\OrderService;
use App\Services\PaymentService;
use App\Services\PurchaseReturnService;
use App\Services\PurchaseService;
use App\Services\StockDocumentService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * A month of realistic demo data for showing the client. Everything goes through the
 * real services with the clock moved back, so ledgers (stock, debts, payments, audit)
 * stay consistent. Safe to re-run: it stops if orders already exist.
 */
class DemoDataSeeder extends Seeder
{
    private const HISTORY_DAYS = 30;

    private User $admin;

    private CarbonImmutable $now;

    /** @var array<string, Product> */
    private array $p = [];

    /** @var array<string, Unit> */
    private array $u = [];

    /** @var array<string, Customer> */
    private array $c = [];

    /** @var array<int, int> */
    private array $methods = [];

    public function run(): void
    {
        if (app()->isProduction() || Order::exists()) {
            $this->command?->warn('Demo data skipped: production, or orders already exist.');

            return;
        }

        $this->admin = User::role(Role::SuperAdmin)->orderBy('id')->firstOrFail();
        $this->methods = PaymentMethod::orderBy('id')->pluck('id')->all();
        $this->u = Unit::all()->keyBy('name')->all();
        $this->now = CarbonImmutable::now('Asia/Kuala_Lumpur');

        try {
            DB::transaction(function (): void {
                $this->at(100, 9);
                $this->catalog();
                $this->floor();
                $this->staff();
                $this->customers();
                $this->purchases();
                $this->history();
                $this->today();
            });
        } finally {
            Carbon::setTestNow();
        }
    }

    /**
     * Moves the clock to a Kuala Lumpur time, never past the real present.
     */
    private function at(int $daysAgo, int $hour, int $minute = 0): void
    {
        Carbon::setTestNow($this->now->subDays($daysAgo)->setTime($hour, $minute)->min($this->now)->utc());
    }

    private function catalog(): void
    {
        $category = fn (string $name, string $area) => Category::firstOrCreate(['name' => $name], ['business_area' => $area]);
        $drinks = $category('Beverages', 'grocery');
        $snacks = $category('Snacks & Staples', 'grocery');
        $kitchen = $category('Kitchen', 'restaurant');
        $bar = $category('Bar & KTV', 'ktv');

        $make = function (Category $category, string $sku, string $name, string $unit, string $price, string $type = 'goods', ?string $barcode = null, ?array $pack = null): void {
            $product = Product::firstOrCreate(['name' => $name], [
                'category_id' => $category->id, 'base_unit_id' => $this->u[$unit]->id, 'sku' => $sku, 'barcode' => $barcode,
                'type' => $type, 'track_stock' => $type !== 'menu_item', 'selling_price' => $price,
            ]);

            if ($pack) {
                $product->units()->firstOrCreate(['unit_id' => $this->u[$pack[0]]->id], ['factor' => $pack[1]]);
            }

            $this->p[$name] = $product;
        };

        $make($drinks, 'BV-001', 'Coca-Cola 330ml', 'can', '3.50', barcode: '9550001001', pack: ['case', '24']);
        $make($drinks, 'BV-002', 'Sprite 330ml', 'can', '3.50', barcode: '9550001002', pack: ['case', '24']);
        $make($drinks, 'BV-003', 'Mineral Water 600ml', 'bottle', '2.00', barcode: '9550001003', pack: ['pack', '12']);
        $make($bar, 'BV-004', 'Tiger Beer 320ml', 'can', '12.00', barcode: '9550001004', pack: ['case', '24']);
        $make($bar, 'BV-005', 'Carlsberg 320ml', 'can', '12.50', barcode: '9550001005', pack: ['case', '24']);
        $make($snacks, 'GR-001', 'Nescafe 3-in-1 20s', 'pack', '15.00', barcode: '9550002001', pack: ['box', '6']);
        $make($snacks, 'GR-002', 'Lays Chips 150g', 'pack', '5.50', barcode: '9550002002');
        $make($snacks, 'GR-003', 'Local Rice 5kg', 'pack', '38.00', barcode: '9550002003');
        $make($snacks, 'GR-004', 'Eggs (tray of 30)', 'pack', '14.00', barcode: '9550002004');
        $make($snacks, 'GR-005', 'Fresh Apples', 'kilogram', '12.90', barcode: '9550002005');
        $make($snacks, 'GR-006', 'Cooking Oil 2L', 'bottle', '18.50', barcode: '9550002006');
        $make($kitchen, 'RM-001', 'Chicken (raw)', 'kilogram', '0.00', 'raw_material');
        $make($kitchen, 'RM-002', 'Jasmine Rice (raw)', 'kilogram', '0.00', 'raw_material');
        $make($kitchen, 'MN-001', 'Nasi Lemak', 'piece', '6.00', 'menu_item');
        $make($kitchen, 'MN-002', 'Fried Rice', 'piece', '9.00', 'menu_item');
        $make($kitchen, 'MN-003', 'Tom Yum Soup', 'piece', '15.00', 'menu_item');
        $make($kitchen, 'MN-004', 'Grilled Chicken Chop', 'piece', '18.00', 'menu_item');
        $make($kitchen, 'MN-005', 'Iced Lemon Tea', 'piece', '4.00', 'menu_item');
        $make($kitchen, 'MN-006', 'Tomyum Fried Noodle', 'piece', '11.00', 'menu_item');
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

    private function staff(): void
    {
        foreach ([['Demo Manager', 'manager@demo.test', Role::Manager], ['Demo Cashier', 'cashier@demo.test', Role::Cashier]] as [$name, $email, $role]) {
            User::firstOrCreate(['email' => $email], ['name' => $name, 'password' => bcrypt('demo12345')])->assignRole($role);
        }
    }

    private function customers(): void
    {
        foreach ([
            'regular' => ['C-001', 'Aunty Kim', '012-345 6789', '500.00'],
            'shop' => ['C-002', 'Kedai Runcit Ah Seng', '016-777 8888', '2000.00'],
            'hawker' => ['C-003', 'Stall 12 Food Court', '019-222 3344', '300.00'],
            'member' => ['C-004', 'Mr. Raju', '011-5555 6677', '150.00'],
            'trader' => ['C-005', 'Tan Brothers Trading', '03-3344 5566', '5000.00'],
        ] as $key => [$code, $name, $phone, $limit]) {
            $this->c[$key] = Customer::firstOrCreate(['code' => $code], ['name' => $name, 'phone' => $phone, 'credit_limit' => $limit]);
        }

        // Old balances of different ages, so the debt aging report fills every column.
        foreach ([['trader', 100, '1200.00'], ['hawker', 75, '220.00'], ['shop', 45, '850.00'], ['regular', 20, '96.50']] as [$key, $daysAgo, $amount]) {
            if (! $this->c[$key]->debts()->exists()) {
                $this->at($daysAgo, 11);
                app(DebtService::class)->addOpeningBalance($this->admin, $this->c[$key], $amount, 'Balance carried from old ledger');
            }
        }
    }

    private function purchases(): void
    {
        $beverages = Supplier::firstOrCreate(['name' => 'ABC Beverage Supply'], ['phone' => '03-7788 9900', 'address' => 'Shah Alam, Selangor']);
        $groceries = Supplier::firstOrCreate(['name' => 'Fresh Mart Wholesale'], ['phone' => '03-5566 1122', 'address' => 'Klang, Selangor']);

        $this->at(35, 9);
        $drinks = $this->receive($beverages, [
            ['Coca-Cola 330ml', 'case', '6', '48.00'], ['Sprite 330ml', 'case', '5', '48.00'], ['Mineral Water 600ml', 'pack', '14', '9.00'],
            ['Tiger Beer 320ml', 'case', '9', '216.00'], ['Carlsberg 320ml', 'case', '4', '228.00'],
        ]);
        $this->at(35, 10);
        $stock = $this->receive($groceries, [
            ['Nescafe 3-in-1 20s', 'box', '7', '66.00'], ['Lays Chips 150g', 'pack', '90', '3.80'], ['Local Rice 5kg', 'pack', '30', '30.00'],
            ['Eggs (tray of 30)', 'pack', '30', '10.50'], ['Fresh Apples', 'kilogram', '30', '8.50'], ['Cooking Oil 2L', 'bottle', '30', '14.00'],
            ['Chicken (raw)', 'kilogram', '40', '9.20'], ['Jasmine Rice (raw)', 'kilogram', '80', '4.80'],
        ]);

        $this->at(32, 15);
        $this->pay($drinks, '2000.00', 1);
        $this->pay($stock, $stock->total, 1);
    }

    private function history(): void
    {
        $baskets = [
            [['Local Rice 5kg', '1'], ['Cooking Oil 2L', '1']],
            [['Nescafe 3-in-1 20s', '1'], ['Lays Chips 150g', '2']],
            [['Coca-Cola 330ml', '6'], ['Fresh Apples', '1.250']],
            [['Mineral Water 600ml', '3'], ['Eggs (tray of 30)', '1']],
            [['Sprite 330ml', '4'], ['Lays Chips 150g', '1']],
            [['Carlsberg 320ml', '4']],
        ];
        $meals = [
            [['Nasi Lemak', '2'], ['Iced Lemon Tea', '2']],
            [['Grilled Chicken Chop', '2'], ['Tom Yum Soup', '1'], ['Mineral Water 600ml', '2']],
            [['Fried Rice', '3'], ['Coca-Cola 330ml', '3']],
            [['Tomyum Fried Noodle', '2'], ['Iced Lemon Tea', '2']],
        ];
        $sold = 0;

        for ($day = self::HISTORY_DAYS; $day >= 1; $day--) {
            if ($day % 7 === 0) {
                $this->at($day, 9, 30);
                app(StockDocumentService::class)->recordUsage($this->admin, [
                    'business_area' => 'restaurant', 'note' => 'Weekly kitchen usage', 'idempotency_key' => (string) Str::uuid(),
                    'items' => [
                        ['product_id' => $this->p['Chicken (raw)']->id, 'quantity' => '6.500'],
                        ['product_id' => $this->p['Jasmine Rice (raw)']->id, 'quantity' => '12'],
                    ],
                ]);
            }

            $this->at($day, 10, 15);
            $this->sell($baskets[$day % 6], $sold++);

            $this->at($day, 12, 30);
            $this->sell($meals[$day % 4], $sold++, ['business_area' => 'restaurant', 'order_type' => 'dine_in', 'restaurant_table_id' => $this->table('T-3')]);

            $this->at($day, 14, 40);
            $this->sell($baskets[($day + 2) % 6], $sold++);

            if ($day === 3) {
                $this->at($day, 15, 30);
                $mistake = $this->sell([['Local Rice 5kg', '1']], 0);
                app(CheckoutService::class)->void($this->admin, $mistake, 'Wrong product scanned');
            }

            if ($day % 5 === 0) {
                $this->at($day, 16);
                $this->sell([['Tiger Beer 320ml', '10'], ['Nescafe 3-in-1 20s', '2']], 0, ['customer_id' => $this->c['shop']->id], '50.00');
            }

            // Busier on some days, so the sales chart is not flat.
            if ($day % 3 !== 0) {
                $this->at($day, 17, 20);
                $this->sell($baskets[($day + 4) % 6], $sold++);
            }

            if (in_array($day, [18, 8], true)) {
                $this->at($day, 18);
                app(DebtService::class)->repay($this->admin, $this->c['shop'], [
                    'amount' => '300.00', 'payment_method_id' => $this->methods[0], 'idempotency_key' => (string) Str::uuid(),
                ]);
            }

            if ($day % 2 === 0) {
                $this->at($day, 19, 10);
                $this->sell($meals[($day + 1) % 4], $sold++, ['business_area' => 'restaurant', 'order_type' => 'takeaway']);
            }

            if ($day % 3 === 1) {
                $this->ktvNight($day, $sold++);
            }

            if ($day === 12) {
                $this->restock();
            }
        }
    }

    private function restock(): void
    {
        $supplier = Supplier::where('name', 'ABC Beverage Supply')->firstOrFail();
        $this->at(12, 23);
        $purchase = $this->receive($supplier, [['Coca-Cola 330ml', 'case', '2', '49.00'], ['Tiger Beer 320ml', 'case', '3', '218.00']]);

        app(PurchaseReturnService::class)->create($this->admin, $purchase, [
            'reason' => 'Dented cans', 'idempotency_key' => (string) Str::uuid(),
            'items' => [['purchase_item_id' => $purchase->items()->where('product_id', $this->p['Coca-Cola 330ml']->id)->value('id'), 'quantity' => '1']],
        ]);
        $this->pay($purchase, '300.00', 2);
    }

    private function ktvNight(int $day, int $sold): void
    {
        $ktv = app(KtvService::class);
        $rooms = ['VIP-1', 'VIP-3', 'STD-1'];

        $this->at($day, 20);
        $session = $ktv->open($this->admin, ['ktv_room_id' => KtvRoom::where('name', $rooms[intdiv($day, 3) % 3])->value('id')]);
        $ktv->addCompanion($this->admin, $session, Companion::where('name', $day % 2 ? 'Susi' : 'Aye')->value('id'), '2');
        $this->addToSession($session->order, [['Tiger Beer 320ml', '6'], ['Lays Chips 150g', '2']]);

        $this->at($day, 21, 15 + $day % 40);
        $order = $ktv->close($session);
        app(CheckoutService::class)->complete($this->admin, $order, [['payment_method_id' => $this->method($sold), 'amount' => $order->total]], '0');
    }

    private function today(): void
    {
        foreach ([
            [9, [['Mineral Water 600ml', '3'], ['Coca-Cola 330ml', '2']]],
            [10, [['Fresh Apples', '0.850'], ['Eggs (tray of 30)', '1']]],
            [11, [['Tiger Beer 320ml', '6'], ['Sprite 330ml', '4']]],
        ] as $index => [$hour, $lines]) {
            $this->at(0, $hour, 40);
            $this->sell($lines, $index);
        }

        $this->at(0, 12, 15);
        $this->sell([['Grilled Chicken Chop', '1'], ['Iced Lemon Tea', '1']], 2, ['business_area' => 'restaurant', 'order_type' => 'dine_in', 'restaurant_table_id' => $this->table('T-1')]);

        // Leaves a few products under the dashboard's low stock line.
        $this->at(0, 12, 30);
        $this->countDownTo(['Lays Chips 150g' => '6', 'Eggs (tray of 30)' => '4', 'Local Rice 5kg' => '7']);

        app(PurchaseService::class)->saveDraft($this->admin, [
            'supplier_id' => Supplier::where('name', 'Fresh Mart Wholesale')->value('id'),
            'items' => [
                ['product_id' => $this->p['Lays Chips 150g']->id, 'unit_id' => $this->u['pack']->id, 'quantity' => '40', 'unit_cost' => '3.80'],
                ['product_id' => $this->p['Eggs (tray of 30)']->id, 'unit_id' => $this->u['pack']->id, 'quantity' => '20', 'unit_cost' => '10.50'],
            ],
        ]);

        Carbon::setTestNow($this->now->subMinutes(50)->utc());
        $ktv = app(KtvService::class);
        $live = $ktv->open($this->admin, ['ktv_room_id' => KtvRoom::where('name', 'VIP-2')->value('id')]);
        $ktv->addCompanion($this->admin, $live, Companion::where('name', 'May')->value('id'), '1');
        $this->addToSession($live->order, [['Tiger Beer 320ml', '4'], ['Lays Chips 150g', '2']]);

        Carbon::setTestNow($this->now->utc());
        $this->order([['Nasi Lemak', '2'], ['Iced Lemon Tea', '2'], ['Fried Rice', '1']], ['business_area' => 'restaurant', 'order_type' => 'dine_in', 'restaurant_table_id' => $this->table('T-2')]);

        // Over Mr. Raju's RM 150 limit, waiting for approval.
        $big = $this->order([['Local Rice 5kg', '3'], ['Cooking Oil 2L', '2']], ['customer_id' => $this->c['member']->id]);
        app(CreditApprovalService::class)->request($this->admin, $big, $big->total);
    }

    /**
     * @param  array<int, array{0: string, 1: string}>  $lines  Product name and quantity in its base unit.
     * @return array<int, array<string, mixed>>
     */
    private function items(array $lines): array
    {
        return array_map(fn (array $line): array => [
            'product_id' => $this->p[$line[0]]->id, 'unit_id' => $this->p[$line[0]]->base_unit_id, 'quantity' => $line[1],
        ], $lines);
    }

    /**
     * @param  array<int, array{0: string, 1: string}>  $lines
     * @param  array<string, mixed>  $extra
     */
    private function order(array $lines, array $extra = []): Order
    {
        return app(OrderService::class)->save($this->admin, [
            'business_area' => 'grocery', 'order_type' => 'retail', 'idempotency_key' => (string) Str::uuid(),
            'items' => $this->items($lines), ...$extra,
        ]);
    }

    /**
     * A completed sale, paid in full unless a smaller amount is given; the rest is credit.
     *
     * @param  array<int, array{0: string, 1: string}>  $lines
     * @param  array<string, mixed>  $extra
     */
    private function sell(array $lines, int $sold, array $extra = [], ?string $paid = null): Order
    {
        $order = $this->order($lines, $extra);
        $paid ??= $order->total;

        return app(CheckoutService::class)->complete($this->admin, $order,
            [['payment_method_id' => $this->method($sold), 'amount' => $paid]], bcsub($order->total, $paid, 2));
    }

    private function method(int $sold): int
    {
        return $this->methods[$sold % count($this->methods)];
    }

    /**
     * @param  array<int, array{0: string, 1: string}>  $lines
     */
    private function addToSession(Order $order, array $lines): void
    {
        app(OrderService::class)->save($this->admin, [
            'business_area' => 'ktv', 'order_type' => 'ktv_session', 'items' => $this->items($lines),
        ], $order);
    }

    private function table(string $label): int
    {
        return RestaurantTable::where('label', $label)->value('id');
    }

    /**
     * @param  array<int, array{0: string, 1: string, 2: string, 3: string}>  $lines  Product, unit, quantity and unit cost.
     */
    private function receive(Supplier $supplier, array $lines): Purchase
    {
        $purchases = app(PurchaseService::class);
        $draft = $purchases->saveDraft($this->admin, [
            'supplier_id' => $supplier->id,
            'items' => array_map(fn (array $line): array => [
                'product_id' => $this->p[$line[0]]->id, 'unit_id' => $this->u[$line[1]]->id, 'quantity' => $line[2], 'unit_cost' => $line[3],
            ], $lines),
        ]);

        return $purchases->receive($this->admin, $draft);
    }

    private function pay(Purchase $purchase, string $amount, int $method): void
    {
        app(PaymentService::class)->paySupplier($this->admin, $purchase, [
            'payment_method_id' => $this->method($method), 'amount' => $amount, 'idempotency_key' => (string) Str::uuid(),
        ]);
    }

    /**
     * @param  array<string, string>  $targets  Product name and the quantity the shelf count found.
     */
    private function countDownTo(array $targets): void
    {
        $items = [];

        foreach ($targets as $name => $target) {
            $change = bcsub($target, InventoryBalance::where('product_id', $this->p[$name]->id)->value('quantity') ?? '0', 3);

            if (bccomp($change, '0', 3) < 0) {
                $items[] = ['product_id' => $this->p[$name]->id, 'quantity_change' => $change];
            }
        }

        if ($items) {
            app(StockDocumentService::class)->adjust($this->admin, [
                'reason' => 'Stock count correction', 'idempotency_key' => (string) Str::uuid(), 'items' => $items,
            ]);
        }
    }
}
