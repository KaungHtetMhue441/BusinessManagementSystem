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
use App\Support\Decimal;
use App\Support\PdfTable;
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

        $done = Order::where('status', OrderStatus::Completed)->whereBetween('completed_at', [$start, $end])->get();
        $voided = Order::where('status', OrderStatus::Voided)->whereBetween('voided_at', [$start, $end])->get();
        $in = Payment::with('method')->where('direction', PaymentDirection::In)
            ->whereBetween('paid_at', [$start, $end])->get();
        $out = Payment::where('direction', PaymentDirection::Out)->whereBetween('paid_at', [$start, $end])->get();

        $report = [
            'date' => $start->copy()->timezone('Asia/Kuala_Lumpur')->toDateString(),
            'sales' => [
                'orders' => $done->count(),
                'gross' => Decimal::sum($done->pluck('subtotal')),
                'discount' => Decimal::sum($done->pluck('discount')),
                'net' => Decimal::sum($done->pluck('total')),
                'paid' => Decimal::sum($done->pluck('paid_amount')),
                'credit' => Decimal::sum($done->pluck('credit_amount')),
                'voided' => $voided->count(),
                'voided_total' => Decimal::sum($voided->pluck('total')),
                'cancelled' => Order::where('status', OrderStatus::Cancelled)->whereBetween('created_at', [$start, $end])->count(),
            ],
            'by_area' => $done->groupBy(fn (Order $order) => $order->business_area->value)
                ->map(fn ($group) => ['orders' => $group->count(), 'net' => Decimal::sum($group->pluck('total'))]),
            'collected' => $in->groupBy(fn (Payment $payment) => $payment->method->name)
                ->map(fn ($group) => Decimal::sum($group->pluck('amount'))),
            'paid_out' => $out->groupBy(fn (Payment $payment) => $payment->purpose->value)->map(fn ($group) => Decimal::sum($group->pluck('amount'))),
        ];

        if ($request->boolean('export')) {
            return $this->export($request, 'daily-sales-'.$start->copy()->timezone('Asia/Kuala_Lumpur')->toDateString(), ['metric', 'value'], [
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
            ->whereIn('order_id', Order::where('status', OrderStatus::Completed)->whereBetween('completed_at', [$start, $end])->select('id'))
            ->get();

        $lines = $items->filter(fn (OrderItem $item) => $item->line_type === LineType::Product)->groupBy('product_id')
            ->map(function ($group) use ($financial) {
                $product = $group->first()->product;
                $revenue = Decimal::sum($group->pluck('line_total'));
                $cost = '0.00';

                foreach ($group as $item) {
                    if ($item->unit_cost !== null) {
                        $cost = bcadd($cost, Decimal::multiply((string) $item->unit_cost, (string) $item->quantity, 2), 2);
                    }
                }

                return [
                    'product' => $product?->name ?? '(removed)',
                    'sku' => $product?->sku,
                    'qty' => Decimal::sum($group->pluck('quantity'), 3),
                    'revenue' => $revenue,
                    ...($financial ? ['cost' => $cost, 'margin' => bcsub($revenue, $cost, 2)] : []),
                ];
            })->sortByDesc('revenue')->values();

        $charges = $items->filter(fn (OrderItem $item) => $item->line_type !== LineType::Product)
            ->groupBy(fn (OrderItem $item) => $item->line_type->value)->map(fn ($group) => Decimal::sum($group->pluck('line_total')));

        if ($request->boolean('export')) {
            return $this->export($request, "product-sales-{$start->toDateString()}-{$end->copy()->subDay()->toDateString()}",
                ['product', 'sku', 'qty', 'revenue', ...($financial ? ['cost', 'margin'] : [])],
                $lines->map(fn ($line) => [$line['product'], $line['sku'], $line['qty'], $line['revenue'], ...($financial ? [$line['cost'], $line['margin']] : [])]));
        }

        return response()->json(['data' => [
            'from' => $start->toDateString(), 'to' => $end->copy()->subDay()->toDateString(),
            'lines' => $lines,
            'charges' => $charges,
            'revenue' => Decimal::sum($lines->pluck('revenue')),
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
                    'total' => Decimal::sum($debts->pluck('outstanding_amount')),
                ];
            })->sortByDesc('total')->values();

        if ($request->boolean('export')) {
            return $this->export($request, 'debt-aging-'.now('Asia/Kuala_Lumpur')->toDateString(),
                ['customer', 'code', '0-30', '31-60', '61-90', '90+', 'total'],
                $rows->map(fn ($row) => [$row['customer'], $row['code'], ...array_values($row['buckets']), $row['total']]));
        }

        return response()->json(['data' => ['customers' => $rows, 'total' => Decimal::sum($rows->pluck('total'))]]);
    }

    /**
     * What the stockroom holds right now.
     */
    public function stockValuation(Request $request): JsonResponse|StreamedResponse
    {
        $financial = $request->user()->can(Permission::ReportsViewFinancial->value);
        $rows = InventoryBalance::with('product:id,name,sku,type')
            ->where('quantity', '!=', 0)->get()
            ->map(fn (InventoryBalance $balance) => [
                'product' => $balance->product?->name,
                'sku' => $balance->product?->sku,
                'type' => $balance->product?->type?->value,
                'quantity' => $balance->quantity,
                ...($financial ? ['average_cost' => $balance->average_cost, 'total_value' => $balance->total_value] : []),
            ])->sortBy('product')->values();

        if ($request->boolean('export')) {
            return $this->export($request, 'stock-valuation-'.now('Asia/Kuala_Lumpur')->toDateString(),
                ['product', 'sku', 'type', 'quantity', ...($financial ? ['average_cost', 'total_value'] : [])],
                $rows->map(fn ($row) => array_values($row)));
        }

        return response()->json(['data' => [
            'lines' => $rows,
            ...($financial ? ['total_value' => Decimal::sum($rows->pluck('total_value'))] : []),
        ]]);
    }

    /**
     * Purchases per supplier over a range.
     */
    public function purchases(Request $request): JsonResponse|StreamedResponse
    {
        [$start, $end] = $this->range($request);

        $rows = Purchase::with('supplier:id,name')->where('status', PurchaseStatus::Received)
            ->whereBetween('received_at', [$start, $end])->get()
            ->groupBy('supplier_id')
            ->map(fn ($group) => [
                'supplier' => $group->first()->supplier?->name ?? '(no supplier)',
                'documents' => $group->count(),
                'total' => Decimal::sum($group->pluck('total')),
                'returned' => Decimal::sum($group->pluck('returned_total')),
                'paid' => Decimal::sum($group->pluck('paid_amount')),
                'owed' => Decimal::sum($group->map(fn (Purchase $p) => bcsub($p->netTotal(), (string) $p->paid_amount, 2))),
            ])->sortByDesc('total')->values();

        if ($request->boolean('export')) {
            return $this->export($request, "purchases-{$start->toDateString()}-{$end->copy()->subDay()->toDateString()}",
                ['supplier', 'documents', 'total', 'returned', 'paid', 'owed'],
                $rows->map(fn ($row) => array_values($row)));
        }

        return response()->json(['data' => ['from' => $start->toDateString(), 'to' => $end->copy()->subDay()->toDateString(), 'lines' => $rows, 'total' => Decimal::sum($rows->pluck('total')), 'owed' => Decimal::sum($rows->pluck('owed'))]]);
    }

    /**
     * Stock in/out lines over a range, newest first.
     */
    public function stockMovements(Request $request): JsonResponse|StreamedResponse
    {
        [$start, $end] = $this->range($request);
        $request->validate(['product_id' => ['nullable', 'integer']]);

        $financial = $request->user()->can(Permission::ReportsViewFinancial->value);
        $query = StockMovement::query()
            ->when($request->integer('product_id'), fn ($q, $id) => $q->where('product_id', $id))
            ->whereBetween('created_at', [$start, $end]);
        $movements = (clone $query)->with('product:id,name,sku', 'user:id,name')->latest('id')->limit(500)->get();

        $lines = $movements->map(fn (StockMovement $movement) => [
            'at' => $movement->created_at,
            'product' => $movement->product?->name,
            'sku' => $movement->product?->sku,
            'type' => $movement->type->value,
            'quantity' => $movement->quantity,
            ...($financial ? ['unit_cost' => $movement->unit_cost, 'total_cost' => $movement->total_cost] : []),
            'quantity_after' => $movement->quantity_after,
            'by' => $movement->user?->name,
        ]);

        if ($request->boolean('export')) {
            return $this->export($request, "stock-movements-{$start->toDateString()}-{$end->copy()->subDay()->toDateString()}",
                ['time', 'product', 'sku', 'type', 'quantity', ...($financial ? ['unit_cost', 'total_cost'] : []), 'quantity_after', 'by'],
                $lines->map(fn ($row) => array_values($row)));
        }

        return response()->json(['data' => [
            'from' => $start->toDateString(), 'to' => $end->copy()->subDay()->toDateString(),
            'in' => bcadd((string) (clone $query)->where('quantity', '>', 0)->sum('quantity'), '0', 3),
            'out' => bcadd((string) (clone $query)->where('quantity', '<', 0)->sum('quantity'), '0', 3),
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
            return $this->export($request, "statement-{$customer->code}-{$start->toDateString()}",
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
            ->where(function ($query): void {
                $query->where('purpose', PaymentPurpose::Purchase)
                    ->orWhere(fn ($refund) => $refund->where('purpose', PaymentPurpose::Refund)->whereNotNull('purchase_id'));
            })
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
            return $this->export($request, "supplier-payments-{$start->toDateString()}",
                ['time', 'number', 'supplier', 'purchase', 'direction', 'method', 'amount', 'by'],
                $rows->map(fn ($row) => array_values($row)));
        }

        return response()->json(['data' => [
            'from' => $start->toDateString(), 'to' => $end->copy()->subDay()->toDateString(),
            'lines' => $rows, 'total_out' => Decimal::sum($rows->where('direction', 'out')->pluck('amount')),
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
    private function export(Request $request, string $filename, array $headers, iterable $rows): StreamedResponse
    {
        abort_unless($request->user()->can(Permission::ReportsExport->value), 403);

        if ($request->query('format') === 'pdf') {
            return response()->streamDownload(function () use ($filename, $headers, $rows): void {
                echo PdfTable::render($filename, $headers, $rows);
            }, "{$filename}.pdf", ['Content-Type' => 'application/pdf']);
        }

        return response()->streamDownload(function () use ($headers, $rows): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, $headers);

            foreach ($rows as $row) {
                fputcsv($out, array_map($this->csvCell(...), $row));
            }

            fclose($out);
        }, "{$filename}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function csvCell(mixed $value): mixed
    {
        if (! is_string($value) || $value === '') {
            return $value;
        }

        return preg_match('/^[=+\-@]/', $value) === 1 && ! is_numeric($value) ? "'".$value : $value;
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
