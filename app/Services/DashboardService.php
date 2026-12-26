<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\Inventory\Alert;
use App\Models\Inventory\Batch;
use App\Models\Inventory\StockLedger;
use App\Models\Inventory\Transfer;
use App\Models\Procurement\ApprovalThreshold;
use App\Models\Procurement\PurchaseOrder;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;

class DashboardService
{
    private const RECENT_ACTIVITY_LIMIT = 10;

    private const WIDGET_VISIBILITY = [
        'admin' => ['low_stock_alerts', 'near_expiry_batches', 'pending_pos', 'expected_deliveries', 'recent_activity'],
        'warehouse_staff' => ['low_stock_alerts', 'near_expiry_batches', 'expected_deliveries', 'recent_activity'],
        'procurement_officer' => ['low_stock_alerts', 'pending_pos', 'expected_deliveries'],
        'approver' => ['pending_pos', 'low_stock_alerts'],
        'senior_manager' => ['pending_pos', 'low_stock_alerts', 'expected_deliveries'],
        'auditor' => ['low_stock_alerts', 'near_expiry_batches', 'pending_pos', 'expected_deliveries', 'recent_activity'],
    ];

    public function buildForUser(User $user): array
    {
        $roleValue = $user->role?->value;
        $widgets = self::WIDGET_VISIBILITY[$roleValue] ?? [];
        $data = [];

        if (in_array('low_stock_alerts', $widgets, true)) {
            $data['low_stock_alerts'] = $this->lowStockAlerts();
        }

        if (in_array('near_expiry_batches', $widgets, true)) {
            $data['near_expiry_batches'] = $this->nearExpiryBatches();
        }

        if (in_array('pending_pos', $widgets, true)) {
            $data['pending_pos'] = $this->pendingPurchaseOrders();
        }

        if (in_array('expected_deliveries', $widgets, true)) {
            $data['expected_deliveries'] = $this->expectedDeliveries();
        }

        if (in_array('recent_activity', $widgets, true)) {
            $data['recent_activity'] = $this->recentActivity();
        }

        return [
            'role_label' => $user->role?->label() ?? 'Unassigned Role',
            'widgets' => $widgets,
            'can_act' => ! $user->hasRole(Role::Auditor) && $user->role !== null,
            'data' => $data,
        ];
    }

    public function lowStockAlerts(int $limit = 10): array
    {
        $items = Alert::active()
            ->with(['product:id,sku,name', 'warehouse:id,code,name'])
            ->latest('triggered_at')
            ->limit($limit)
            ->get();

        return [
            'available' => true,
            'items' => $items,
            'count' => Alert::active()->count(),
        ];
    }

    public function nearExpiryBatches(int $limit = 10): array
    {
        if (! Schema::hasTable('batches') || ! Schema::hasColumn('batches', 'status') || ! Schema::hasColumn('batches', 'expiry_date')) {
            return [
                'available' => false,
                'items' => collect(),
                'count' => 0,
                'reason' => 'Batch expiry tracking data is currently unavailable.',
            ];
        }

        $windowEnd = now()->startOfDay()->addDays((int) config('batch.near_expiry_days', 30))->toDateString();

        $query = Batch::query()
            ->where(function (Builder $builder) use ($windowEnd) {
                $builder->whereIn('status', [Batch::STATUS_NEAR_EXPIRY, Batch::STATUS_EXPIRED])
                    ->orWhere(function (Builder $activeNearExpiry) use ($windowEnd) {
                        $activeNearExpiry->where('status', Batch::STATUS_ACTIVE)
                            ->whereNotNull('expiry_date')
                            ->whereDate('expiry_date', '<=', $windowEnd);
                    });
            });

        $items = (clone $query)
            ->with(['product:id,sku,name', 'warehouse:id,code,name'])
            ->orderBy('expiry_date')
            ->limit($limit)
            ->get();

        return [
            'available' => true,
            'items' => $items,
            'count' => (clone $query)->count(),
        ];
    }

    public function pendingPurchaseOrders(int $limit = 10): array
    {
        if (! Schema::hasTable('purchase_orders') || ! Schema::hasColumn('purchase_orders', 'status')) {
            return [
                'available' => false,
                'items' => collect(),
                'count' => 0,
                'reason' => 'Purchase order data is currently unavailable.',
            ];
        }

        $items = PurchaseOrder::query()
            ->with(['supplier:id,name', 'warehouse:id,code,name', 'submitter:id,name'])
            ->where('status', 'submitted')
            ->orderByDesc('submitted_at')
            ->orderByDesc('created_at')
            ->limit($limit)
            ->get();

        return [
            'available' => true,
            'items' => $items,
            'count' => PurchaseOrder::where('status', 'submitted')->count(),
            'role_labels' => ApprovalThreshold::ROLES,
        ];
    }

    public function expectedDeliveries(int $limit = 10): array
    {
        $transferStatuses = [Transfer::STATUS_IN_TRANSIT, Transfer::STATUS_PARTIALLY_RECEIVED];

        $transfers = Transfer::query()
            ->with(['sourceWarehouse:id,code,name', 'destinationWarehouse:id,code,name'])
            ->whereIn('status', $transferStatuses)
            ->latest('dispatched_at')
            ->limit($limit)
            ->get();

        $transfersCount = Transfer::whereIn('status', $transferStatuses)->count();
        $poAvailable = Schema::hasTable('purchase_orders') && Schema::hasColumn('purchase_orders', 'status');
        $purchaseOrders = collect();
        $poCount = 0;

        if ($poAvailable) {
            $poStatuses = ['approved', 'partially_received'];

            $purchaseOrders = PurchaseOrder::query()
                ->with(['supplier:id,name', 'warehouse:id,code,name'])
                ->whereIn('status', $poStatuses)
                ->orderByRaw('expected_delivery_date IS NULL, expected_delivery_date ASC')
                ->limit($limit)
                ->get();

            $poCount = PurchaseOrder::whereIn('status', $poStatuses)->count();
        }

        return [
            'available' => true,
            'transfers' => $transfers,
            'transfers_count' => $transfersCount,
            'purchase_orders_available' => $poAvailable,
            'purchase_orders' => $purchaseOrders,
            'purchase_orders_count' => $poCount,
            'purchase_orders_reason' => 'Purchase order data is currently unavailable.',
            'count' => $transfersCount + $poCount,
        ];
    }

    public function recentActivity(int $limit = self::RECENT_ACTIVITY_LIMIT): array
    {
        $items = StockLedger::query()
            ->with(['product:id,sku,name', 'warehouse:id,code,name', 'user:id,name'])
            ->latest('created_at')
            ->latest('id')
            ->limit($limit)
            ->get();

        return [
            'available' => true,
            'items' => $items,
            'count' => StockLedger::count(),
        ];
    }
}
