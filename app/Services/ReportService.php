<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\Inventory\Alert;
use App\Models\Inventory\StockLedger;
use App\Models\MasterData\Product;
use App\Models\MasterData\Warehouse;
use App\Models\Procurement\PurchaseOrder;
use App\Models\Procurement\Receiving;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Feature 24 - Inventory and Procurement Reporting.
 *
 * Every report returns the same shape (columns, rows, summary), so the page,
 * the PDF and the CSV all show exactly the same numbers.
 */
class ReportService
{
    private const REPORTS = [
        'movements' => [
            'title' => 'Stock movements',
            'about' => 'Every ledger entry in the period.',
            'roles' => [Role::Admin, Role::WarehouseStaff, Role::Approver, Role::SeniorManager, Role::Auditor],
        ],
        'valuation' => [
            'title' => 'Inventory value',
            'about' => 'Stock on hand at the end of the "to" date, at weighted average cost. The "from" date is not used.',
            'roles' => [Role::Admin, Role::Approver, Role::SeniorManager, Role::Auditor],
        ],
        'supplier-performance' => [
            'title' => 'Supplier performance',
            'about' => 'Based on purchase orders approved in the period.',
            'roles' => [Role::Admin, Role::ProcurementOfficer, Role::Approver, Role::SeniorManager, Role::Auditor],
        ],
        'purchasing' => [
            'title' => 'Purchasing activity',
            'about' => 'Purchase orders created in the period.',
            'roles' => [Role::Admin, Role::ProcurementOfficer, Role::Approver, Role::SeniorManager, Role::Auditor],
        ],
        'shortages' => [
            'title' => 'Stock shortages',
            'about' => 'Low-stock alerts raised in the period.',
            'roles' => [Role::Admin, Role::WarehouseStaff, Role::ProcurementOfficer, Role::Approver, Role::SeniorManager, Role::Auditor],
        ],
    ];

    private const COMMITTED_STATUSES = ['approved', 'partially_received', 'received', 'closed'];

    public function __construct(private readonly InventoryValuationService $valuation) {}

    /** @return array<string, string> report key => title, limited to what the user may open */
    public function availableTo(User $user): array
    {
        return collect(self::REPORTS)
            ->filter(fn (array $report) => $user->hasRole(...$report['roles']))
            ->map(fn (array $report) => $report['title'])
            ->all();
    }

    /** @param array{from: string, to: string, warehouse_id?: int|string|null} $filters */
    public function build(string $report, array $filters): array
    {
        $from = Carbon::parse($filters['from'])->startOfDay();
        $to = Carbon::parse($filters['to'])->endOfDay();
        $warehouseId = filled($filters['warehouse_id'] ?? null) ? (int) $filters['warehouse_id'] : null;

        $result = match ($report) {
            'movements' => $this->movements($from, $to, $warehouseId),
            'valuation' => $this->valuation($to, $warehouseId),
            'supplier-performance' => $this->supplierPerformance($from, $to, $warehouseId),
            'purchasing' => $this->purchasing($from, $to, $warehouseId),
            'shortages' => $this->shortages($from, $to, $warehouseId),
        };

        return $result + [
            'title' => self::REPORTS[$report]['title'],
            'about' => self::REPORTS[$report]['about'],
            'warehouse' => $warehouseId ? Warehouse::findOrFail($warehouseId)->name : 'All warehouses',
        ];
    }

    private function movements(Carbon $from, Carbon $to, ?int $warehouseId): array
    {
        $entries = StockLedger::with(['product:id,sku,name', 'warehouse:id,name', 'user:id,name'])
            ->whereBetween('recorded_at', [$from, $to])
            ->when($warehouseId, fn (Builder $query) => $query->where('warehouse_id', $warehouseId))
            ->orderBy('id')->get();

        return [
            'columns' => ['Date', 'Type', 'SKU', 'Product', 'Warehouse', 'Quantity', 'Reference', 'User'],
            'rows' => $entries->map(fn (StockLedger $entry) => [
                $entry->recorded_at->format('Y-m-d H:i'),
                $this->label($entry->type),
                $entry->product->sku,
                $entry->product->name,
                $entry->warehouse->name,
                $entry->quantity,
                trim($this->label((string) $entry->reference_type).($entry->reference_id ? " #{$entry->reference_id}" : '')),
                $entry->user?->name ?? '',
            ])->all(),
            'summary' => [
                'Units in' => (int) $entries->where('quantity', '>', 0)->sum('quantity'),
                'Units out' => (int) abs($entries->where('quantity', '<', 0)->sum('quantity')),
                'Net change' => (int) $entries->sum('quantity'),
            ],
        ];
    }

    private function valuation(Carbon $to, ?int $warehouseId): array
    {
        $products = Product::orderBy('sku')->get()->keyBy('id');
        $warehouses = Warehouse::orderBy('name')->pluck('name', 'id');
        $states = $this->valuation->asOf($to);
        $rows = [];
        $units = 0;
        $total = 0.0;

        foreach ($products as $id => $product) {
            foreach ($warehouses as $key => $name) {
                $quantity = $states[$id]['warehouses'][$key] ?? 0;
                if ($quantity === 0 || ($warehouseId && $key !== $warehouseId)) {
                    continue;
                }
                $value = round($quantity * $states[$id]['average'], 2);
                $units += $quantity;
                $total += $value;
                $rows[] = [$product->sku, $product->name, $name, $quantity, $this->number($states[$id]['average'], 4), $this->number($value)];
            }
        }

        return [
            'columns' => ['SKU', 'Product', 'Warehouse', 'On hand', 'Average cost', 'Value'],
            'rows' => $rows,
            'summary' => ['Units on hand' => $units, 'Total value' => $this->number($total)],
        ];
    }

    private function supplierPerformance(Carbon $from, Carbon $to, ?int $warehouseId): array
    {
        $orders = PurchaseOrder::with([
            'supplier:id,name', 'items.receiptLines', 'items.inspections',
            // A quarantine release is a stock decision, not a delivery by the supplier.
            'receipts' => fn ($query) => $query->whereDoesntHave('releasedInspection'),
        ])
            ->whereIn('status', self::COMMITTED_STATUSES)
            ->whereBetween('reviewed_at', [$from, $to])
            ->when($warehouseId, fn (Builder $query) => $query->where('warehouse_id', $warehouseId))
            ->get();

        $rows = $orders->groupBy('supplier_id')->map(function ($orders) {
            $items = $orders->flatMap->items;
            $dated = $orders->whereNotNull('expected_delivery_date');
            $deliveries = $dated->sum(fn (PurchaseOrder $order) => $order->receipts->count());
            $onTime = $dated->sum(fn (PurchaseOrder $order) => $order->receipts
                ->filter(fn (Receiving $receipt) => $receipt->created_at->lte($order->expected_delivery_date->copy()->endOfDay()))
                ->count());
            $ordered = $items->sum('ordered_quantity');
            $received = $items->sum(fn ($item) => $item->receivedQuantity());
            // Extra units on one line must not hide a shortage on another.
            $filled = $items->sum(fn ($item) => min($item->ordered_quantity, $item->receivedQuantity()));
            $rejected = $items->sum(fn ($item) => $item->inspections->sum(fn ($inspection) => $inspection->totalRejected()));

            return [
                $orders->first()->supplier->name,
                $orders->count(),
                $orders->sum(fn (PurchaseOrder $order) => $order->receipts->count()),
                $this->percent($onTime, $deliveries),
                $ordered,
                $received,
                $this->percent($filled, $ordered),
                $rejected,
                $this->percent($rejected, $received + $rejected),
            ];
        })->sortBy(fn (array $row) => $row[0])->values()->all();

        return [
            'columns' => ['Supplier', 'Orders', 'Deliveries', 'On time', 'Ordered', 'Accepted', 'Fill rate', 'Rejected', 'Rejection rate'],
            'rows' => $rows,
            'summary' => ['Suppliers' => count($rows), 'Orders' => $orders->count()],
        ];
    }

    private function purchasing(Carbon $from, Carbon $to, ?int $warehouseId): array
    {
        $orders = PurchaseOrder::with(['supplier:id,name', 'warehouse:id,name', 'items.receiptLines'])
            ->whereBetween('created_at', [$from, $to])
            ->when($warehouseId, fn (Builder $query) => $query->where('warehouse_id', $warehouseId))
            ->orderBy('id')->get();
        $committed = $orders->whereIn('status', self::COMMITTED_STATUSES);

        return [
            'columns' => ['Order', 'Created', 'Supplier', 'Warehouse', 'Status', 'Ordered', 'Received', 'Total'],
            'rows' => $orders->map(fn (PurchaseOrder $order) => [
                "PO-{$order->id}",
                $order->created_at->format('Y-m-d'),
                $order->supplier->name,
                $order->warehouse->name,
                $this->label($order->status),
                $order->items->sum('ordered_quantity'),
                $order->items->sum(fn ($item) => $item->receivedQuantity()),
                $this->number((float) $order->total_amount),
            ])->all(),
            'summary' => [
                'Orders' => $orders->count(),
                'Approved orders' => $committed->count(),
                'Approved value' => $this->number((float) $committed->sum('total_amount')),
            ],
        ];
    }

    private function shortages(Carbon $from, Carbon $to, ?int $warehouseId): array
    {
        $alerts = Alert::with(['product:id,sku,name', 'warehouse:id,name'])
            ->whereBetween('triggered_at', [$from, $to])
            ->when($warehouseId, fn (Builder $query) => $query->where('warehouse_id', $warehouseId))
            ->orderBy('triggered_at')->orderBy('id')->get();

        return [
            'columns' => ['Raised', 'SKU', 'Product', 'Warehouse', 'Last stock', 'Minimum', 'Short by', 'Resolved'],
            'rows' => $alerts->map(fn (Alert $alert) => [
                $alert->triggered_at->format('Y-m-d'),
                $alert->product->sku,
                $alert->product->name,
                $alert->warehouse->name,
                $alert->current_stock,
                $alert->min_level,
                max(0, $alert->min_level - $alert->current_stock),
                $alert->resolved_at?->format('Y-m-d') ?? 'Still short',
            ])->all(),
            'summary' => ['Raised' => $alerts->count(), 'Still short' => $alerts->whereNull('resolved_at')->count()],
        ];
    }

    private function label(string $value): string
    {
        return ucfirst(str_replace('_', ' ', $value));
    }

    private function number(float $value, int $decimals = 2): string
    {
        return number_format($value, $decimals, '.', '');
    }

    private function percent(int|float $part, int|float $whole): string
    {
        return $whole > 0 ? number_format($part / $whole * 100, 1).'%' : 'No data';
    }
}
