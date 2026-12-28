<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\DebtStatus;
use App\Enums\LineType;
use App\Enums\OrderStatus;
use App\Enums\PaymentDirection;
use App\Enums\PaymentPurpose;
use App\Enums\Permission;
use App\Enums\PurchaseStatus;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Debt;
use App\Models\InventoryBalance;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Purchase;
use App\Models\StockMovement;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Read-only reporting. Everything is computed from the ledgers, live.
 */
class ReportController extends Controller
{
    /**
     * Sales for one Kuala Lumpur day: totals, areas, methods, voids.
     */
    public function dailySales(Request $request): JsonResponse|StreamedResponse
    {
        [$start, $end] = $this->day($request);

        $orders = Order::whereBetween('created_at', [$start, $end])->get();
        $done = $orders->where('status', OrderStatus::Completed);
        $in = Payment::with('method')->where('direction', PaymentDirection::In)
            ->whereBetween('paid_at', [$start, $end])->get();
        $out = Payment::where('direction', PaymentDirection::Out)->whereBetween('paid_at', [$start, $end])->get();

        $report = [
            'date' => $start->toDateString(),
            'sales' => [
                'orders' => $done->count(),
                'gross' => $done->sum('subtotal'),
                'discount' => $done->sum('discount'),
                'net' => $done->sum('total'),
                'paid' => $done->sum('paid_amount'),
                'credit' => $done->sum('credit_amount'),
                'voided' => $orders->where('status', OrderStatus::Voided)->count(),
                'voided_total' => $orders->where('status', OrderStatus::Voided)->sum('total'),
                'cancelled' => $orders->where('status', OrderStatus::Cancelled)->count(),
            ],
            'by_area' => $done->groupBy(fn (Order $order) => $order->business_area->value)
                ->map(fn ($group) => ['orders' => $group->count(), 'net' => $group->sum('total')]),
            'collected' => $in->groupBy(fn (Payment $payment) => $payment->method->name)
                ->map(fn ($group) => $group->sum('amount')),
            'paid_out' => $out->groupBy(fn (Payment $payment) => $payment->purpose->value)->map(fn ($group) => $group->sum('amount')),
        ];

        if ($request->boolean('export')) {
            return $this->exportCsv($request, "daily-sales-{$start->toDateString()}.csv", ['metric', 'value'], [
                ...collect($report['sales'])->map(fn ($v, $k) => [$k, $v])->values()->all(),
                ...collect($report['by_area'])->map(fn ($row, $area) => ["area:{$area}", $row['net']])->values()->all(),
                ...collect($report['collected'])->map(fn ($v, $k) => ["collected:{$k}", $v])->values()->all(),
                ...collect($report['paid_out'])->map(fn ($v, $k) => ["paid_out:{$k}", $v])->values()->all(),
            ]);
        }

        return response()->json(['data' => $report]);
    }

    /**
     * Units sold and revenue per product over a range; margin needs view_financial.
     */
    public function productSales(Request $request): JsonResponse|StreamedResponse
    {
        [$start, $end] = $this->range($request);
        $financial = $request->user()->can(Permission::ReportsViewFinancial->value);

        $items = OrderItem::with('product:id,name,sku,type')->whereNull('voided_at')
            ->whereIn('order_id', Order::where('status', OrderStatus::Completed)->whereBetween('created_at', [$start, $end])->select('id'))
            ->get();

        $lines = $items->filter(fn (OrderItem $item) => $item->line_type === LineType::Product)->groupBy('product_id')
            ->map(function ($group) use ($financial) {
                $product = $group->first()->product;
                $revenue = $group->sum('line_total');
                $cost = $group->sum(fn ($item) => $item->unit_cost === null ? 0 : $item->unit_cost * $item->quantity);

                return [
                    'product' => $product?->name ?? '(removed)',
                    'sku' => $product?->sku,
                    'qty' => $group->sum('quantity'),
                    'revenue' => $revenue,
                    ...($financial ? ['cost' => $cost, 'margin' => bcsub($revenue, $cost, 2)] : []),
                ];
            })->sortByDesc('revenue')->values();

        $charges = $items->filter(fn (OrderItem $item) => $item->line_type !== LineType::Product)
            ->groupBy(fn (OrderItem $item) => $item->line_type->value)->map(fn ($group) => $group->sum('line_total'));

        if ($request->boolean('export')) {
            return $this->exportCsv($request, "product-sales-{$start->toDateString()}-{$end->copy()->subDay()->toDateString()}.csv",
                ['product', 'sku', 'qty', 'revenue', ...($financial ? ['cost', 'margin'] : [])],
                $lines->map(fn ($line) => [$line['product'], $line['sku'], $line['qty'], $line['revenue'], ...($financial ? [$line['cost'], $line['margin']] : [])]));
        }

        return response()->json(['data' => [
            'from' => $start->toDateString(), 'to' => $end->copy()->subDay()->toDateString(),
            'lines' => $lines,
            'charges' => $charges,
            'revenue' => $lines->sum('revenue'),
        ]]);
    }

    /**
     * Every open debt, aged by how long ago it was issued.
     */
    public function debtAging(Request $request): JsonResponse|StreamedResponse
    {
        $buckets = ['0-30' => '0.00', '31-60' => '0.00', '61-90' => '0.00', '90+' => '0.00'];
        $now = now('Asia/Kuala_Lumpur');

        $rows = Debt::with('customer:id,name,code')->whereIn('status', [DebtStatus::Open, DebtStatus::Partial])
            ->where('outstanding_amount', '>', 0)->get()
            ->groupBy('customer_id')
            ->map(function ($debts) use ($buckets, $now) {
                $aged = $buckets;

                foreach ($debts as $debt) {
                    $days = (int) $debt->created_at->setTimezone('Asia/Kuala_Lumpur')->diffInDays($now);
                    $bucket = match (true) {
                        $days <= 30 => '0-30',
                        $days <= 60 => '31-60',
                        $days <= 90 => '61-90',
                        default => '90+',
                    };
                    $aged[$bucket] = bcadd($aged[$bucket], (string) $debt->outstanding_amount, 2);
                }

                return [
                    'customer' => $debts->first()->customer?->name,
                    'code' => $debts->first()->customer?->code,
                    'buckets' => $aged,
                    'total' => $debts->sum('outstanding_amount'),
                ];
            })->sortByDesc('total')->values();

        if ($request->boolean('export')) {
            return $this->exportCsv($request, 'debt-aging-'.now('Asia/Kuala_Lumpur')->toDateString().'.csv',
                ['customer', 'code', '0-30', '31-60', '61-90', '90+', 'total'],
                $rows->map(fn ($row) => [$row['customer'], $row['code'], ...array_values($row['buckets']), $row['total']]));
        }

        return response()->json(['data' => ['customers' => $rows, 'total' => $rows->sum('total')]]);
    }

    /**
     * What the stockroom holds right now.
     */
    public function stockValuation(Request $request): JsonResponse|StreamedResponse
    {
        $rows = InventoryBalance::with('product:id,name,sku,type')
            ->where('quantity', '!=', 0)->get()
            ->map(fn (InventoryBalance $balance) => [
                'product' => $balance->product?->name,
                'sku' => $balance->product?->sku,
                'type' => $balance->product?->type?->value,
                'quantity' => $balance->quantity,
                'average_cost' => $balance->average_cost,
                'total_value' => $balance->total_value,
            ])->sortBy('product')->values();

        if ($request->boolean('export')) {
            return $this->exportCsv($request, 'stock-valuation-'.now('Asia/Kuala_Lumpur')->toDateString().'.csv',
                ['product', 'sku', 'type', 'quantity', 'average_cost', 'total_value'],
                $rows->map(fn ($row) => array_values($row)));
        }

        return response()->json(['data' => ['lines' => $rows, 'total_value' => $rows->sum('total_value')]]);
    }

    /**
     * Purchases per supplier over a range.
     */
    public function purchases(Request $request): JsonResponse|StreamedResponse
    {
        [$start, $end] = $this->range($request);

        $rows = Purchase::with('supplier:id,name')->where('status', '!=', PurchaseStatus::Cancelled)
            ->whereBetween('created_at', [$start, $end])->get()
            ->groupBy('supplier_id')
            ->map(fn ($group) => [
                'supplier' => $group->first()->supplier?->name ?? '(no supplier)',
                'documents' => $group->count(),
                'total' => $group->sum('total'),
                'paid' => $group->sum('paid_amount'),
                'owed' => $group->sum(fn ($p) => bcsub((string) $p->total, (string) $p->paid_amount, 2)),
            ])->sortByDesc('total')->values();

        if ($request->boolean('export')) {
            return $this->exportCsv($request, "purchases-{$start->toDateString()}-{$end->copy()->subDay()->toDateString()}.csv",
                ['supplier', 'documents', 'total', 'paid', 'owed'],
                $rows->map(fn ($row) => array_values($row)));
        }

        return response()->json(['data' => ['from' => $start->toDateString(), 'to' => $end->copy()->subDay()->toDateString(), 'lines' => $rows, 'total' => $rows->sum('total'), 'owed' => $rows->sum('owed')]]);
    }

    /**
     * Stock in/out lines over a range, newest first.
     */
    public function stockMovements(Request $request): JsonResponse|StreamedResponse
    {
        [$start, $end] = $this->range($request);
        $request->validate(['product_id' => ['nullable', 'integer']]);

        $movements = StockMovement::with('product:id,name,sku', 'user:id,name')
            ->when($request->integer('product_id'), fn ($q, $id) => $q->where('product_id', $id))
            ->whereBetween('created_at', [$start, $end])->latest('id')->limit(500)->get();

        $lines = $movements->map(fn (StockMovement $movement) => [
            'at' => $movement->created_at,
            'product' => $movement->product?->name,
            'sku' => $movement->product?->sku,
            'type' => $movement->type->value,
            'quantity' => $movement->quantity,
            'unit_cost' => $movement->unit_cost,
            'total_cost' => $movement->total_cost,
            'quantity_after' => $movement->quantity_after,
            'by' => $movement->user?->name,
        ]);

        if ($request->boolean('export')) {
            return $this->exportCsv($request, "stock-movements-{$start->toDateString()}-{$end->copy()->subDay()->toDateString()}.csv",
                ['time', 'product', 'sku', 'type', 'quantity', 'unit_cost', 'total_cost', 'quantity_after', 'by'],
                $lines->map(fn ($row) => array_values($row)));
        }

        return response()->json(['data' => [
            'from' => $start->toDateString(), 'to' => $end->copy()->subDay()->toDateString(),
            'in' => $movements->where('quantity', '>', 0)->sum('quantity'),
            'out' => $movements->where('quantity', '<', 0)->sum('quantity'),
            'lines' => $lines,
        ]]);
    }

    /**
     * A customer's ledger over a range: opening balance, every transaction, closing.
     */
    public function customerStatement(Request $request): JsonResponse|StreamedResponse
    {
        $data = $request->validate([
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        [$start, $end] = $this->range($request);
        $customer = Customer::findOrFail($data['customer_id']);

        $before = $customer->debtTransactions()->where('created_at', '<', $start)->latest('id')->first();
        $rows = $customer->debtTransactions()->with(['user:id,name', 'payment.method', 'debt:id,order_id'])
            ->whereBetween('created_at', [$start, $end])->orderBy('id')->get()
            ->map(fn ($t) => [
                'at' => $t->created_at,
                'type' => $t->type->value,
                'debt_id' => $t->debt_id,
                'order_id' => $t->debt?->order_id,
                'method' => $t->payment?->method?->name,
                'amount' => $t->amount,
                'balance' => $t->balance_after,
                'by' => $t->user?->name,
            ]);

        $opening = $before?->balance_after ?? '0.00';
        $closing = $rows->last()['balance'] ?? $opening;

        if ($request->boolean('export')) {
            return $this->exportCsv($request, "statement-{$customer->code}-{$start->toDateString()}.csv",
                ['time', 'type', 'method', 'amount', 'balance', 'by'],
                $rows->map(fn ($row) => [$row['at'], $row['type'], $row['method'], $row['amount'], $row['balance'], $row['by']]));
        }

        return response()->json(['data' => [
            'customer' => ['name' => $customer->name, 'code' => $customer->code],
            'from' => $start->toDateString(), 'to' => $end->copy()->subDay()->toDateString(),
            'opening' => $opening, 'rows' => $rows, 'closing' => $closing,
        ]]);
    }

    /**
     * Every supplier payment (and reversal) in a range.
     */
    public function supplierPayments(Request $request): JsonResponse|StreamedResponse
    {
        [$start, $end] = $this->range($request);

        $rows = Payment::with(['method', 'user:id,name', 'purchase.supplier:id,name'])
            ->where('purpose', PaymentPurpose::Purchase)
            ->whereBetween('paid_at', [$start, $end])->latest('id')->get()
            ->map(fn (Payment $payment) => [
                'at' => $payment->paid_at,
                'number' => $payment->number,
                'supplier' => $payment->purchase?->supplier?->name ?? '—',
                'purchase' => $payment->purchase?->number,
                'direction' => $payment->direction->value,
                'method' => $payment->method->name,
                'amount' => $payment->amount,
                'by' => $payment->user?->name,
            ]);

        if ($request->boolean('export')) {
            return $this->exportCsv($request, "supplier-payments-{$start->toDateString()}.csv",
                ['time', 'number', 'supplier', 'purchase', 'direction', 'method', 'amount', 'by'],
                $rows->map(fn ($row) => array_values($row)));
        }

        return response()->json(['data' => [
            'from' => $start->toDateString(), 'to' => $end->copy()->subDay()->toDateString(),
            'lines' => $rows, 'total_out' => $rows->where('direction', 'out')->sum('amount'),
        ]]);
    }

    /**
     * Who did what, newest first.
     */
    public function auditLogs(Request $request): JsonResponse
    {
        $request->validate(['user_id' => ['nullable', 'integer'], 'action' => ['nullable', 'string', 'max:60'], 'date' => ['nullable', 'date_format:Y-m-d']]);
        [$start, $end] = $request->filled('date') ? $this->day($request) : [null, null];

        return response()->json(['data' => AuditLog::with('user:id,name')
            ->when($request->integer('user_id'), fn ($q, $id) => $q->where('user_id', $id))
            ->when($request->string('action')->isNotEmpty(), fn ($q) => $q->where('action', 'like', $request->string('action')->limit(60, '')->toString().'%'))
            ->when($start, fn ($q) => $q->whereBetween('created_at', [$start, $end]))
            ->latest('id')->paginate(50)->withQueryString()
            ->through(fn (AuditLog $log) => [
                ...$log->only(['id', 'action', 'auditable_type', 'auditable_id', 'old_values', 'new_values', 'ip_address', 'created_at']),
                'user' => $log->user?->name,
            ])]);
    }

    /**
     * @param  array<int, string>  $headers
     * @param  iterable<int, array<int, mixed>>  $rows
     */
    private function exportCsv(Request $request, string $filename, array $headers, iterable $rows): StreamedResponse
    {
        abort_unless($request->user()->can(Permission::ReportsExport->value), 403);

        return response()->streamDownload(function () use ($headers, $rows): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, $headers);

            foreach ($rows as $row) {
                fputcsv($out, $row);
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function day(Request $request): array
    {
        $date = $request->validate(['date' => ['nullable', 'date_format:Y-m-d']])['date'] ?? now('Asia/Kuala_Lumpur')->toDateString();
        $start = Carbon::parse($date, 'Asia/Kuala_Lumpur')->utc();

        return [$start, $start->copy()->addDay()];
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function range(Request $request): array
    {
        $data = $request->validate(['from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from']]);
        $from = Carbon::parse($data['from'] ?? now('Asia/Kuala_Lumpur')->startOfMonth()->toDateString(), 'Asia/Kuala_Lumpur')->utc();
        $to = Carbon::parse($data['to'] ?? now('Asia/Kuala_Lumpur')->toDateString(), 'Asia/Kuala_Lumpur')->addDay()->utc();

        return [$from, $to];
    }
}
