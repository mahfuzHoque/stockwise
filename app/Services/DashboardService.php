<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\Inventory\Alert;
use App\Models\Inventory\StockLedger;
use App\Models\Inventory\Transfer;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Feature 25 - Operational Dashboard.
 *
 * All aggregation lives here so DashboardController stays a one-liner and
 * the Blade views contain no queries, per the spec.
 *
 * IMPORTANT - read this before changing widget visibility or queries.
 * ----------------------------------------------------------------------
 * Two of the five widgets this feature asks for depend on features that, on
 * inspection of the codebase, are NOT actually implemented yet despite being
 * listed as done:
 *
 *   - Near-Expiry Batches needs a `batches` table / Batch model (Feature 15).
 *     Neither exists anywhere in the codebase (no migration, no model).
 *   - Pending POs & Approvals and the PO half of Expected Deliveries need a
 *     real `purchase_orders` table with a status column (Feature 9/10/11).
 *     The existing `purchase_orders` migration only creates `id` and
 *     `timestamps()` - there is no status, supplier, or total column yet,
 *     and PurchaseOrderController/ReceivingController are empty stubs.
 *
 * Rather than guessing at a schema your teammates haven't built yet, every
 * method below checks Schema::hasTable()/hasColumn() first and returns
 * `available => false` with a human-readable reason when the dependency
 * isn't there. The Blade partials render a "not available yet" placeholder
 * in that case instead of an empty table. THE MOMENT a teammate adds a real
 * `batches` table (with a Product/Warehouse FK and an `expiry_date` column)
 * or a real `purchase_orders.status` column, these methods will start
 * returning live data automatically - no dashboard code changes needed,
 * as long as the column names match what's documented in each method below.
 */
class DashboardService
{
    private const RECENT_ACTIVITY_LIMIT = 10;

    private const WIDGET_VISIBILITY = [
        'admin' => ['low_stock_alerts', 'near_expiry_batches', 'pending_pos', 'expected_deliveries', 'recent_activity'],
        'warehouse_staff' => ['low_stock_alerts', 'near_expiry_batches', 'expected_deliveries', 'recent_activity'],
        'procurement_officer' => ['low_stock_alerts', 'pending_pos', 'expected_deliveries'],
        'approver' => ['pending_pos', 'low_stock_alerts'],
        'auditor' => ['low_stock_alerts', 'near_expiry_batches', 'pending_pos', 'expected_deliveries', 'recent_activity'],
    ];

    /**
     * Build everything the dashboard view needs for one user in one pass:
     * which widgets they may see, each widget's data, and whether action
     * buttons should render (Auditor is read-only everywhere).
     *
     * @return array{widgets: string[], can_act: bool, data: array<string, mixed>}
     */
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
            'widgets' => $widgets,
            'can_act' => ! $user->hasRole(Role::Auditor),
            'data' => $data,
        ];
    }

    /**
     * Widget 1: Low-Stock Alerts (Feature 5). Fully live.
     */
    public function lowStockAlerts(int $limit = 10): array
    {
        $items = Alert::active()
            ->with(['product', 'warehouse'])
            ->latest('triggered_at')
            ->limit($limit)
            ->get();

        return [
            'available' => true,
            'items' => $items,
            'count' => Alert::active()->count(),
        ];
    }

    /**
     * Widget 2: Near-Expiry Batches (Feature 15). Not implemented in the
     * codebase yet - see the class doc-block. Expected contract once it is:
     * a `batches` table with at least `product_id`, `warehouse_id`,
     * `expiry_date`, `quantity`, and a `status` column whose values include
     * something like 'near_expiry' and 'expired'.
     */
    public function nearExpiryBatches(int $limit = 10): array
    {
        if (! Schema::hasTable('batches')) {
            return [
                'available' => false,
                'items' => collect(),
                'count' => 0,
                'reason' => 'Feature 15 (Batch Expiry Tracking) has not been implemented yet - there is no "batches" table in the database.',
            ];
        }

        // Defensive even once the table exists: don't assume column names
        // that haven't been confirmed.
        if (! Schema::hasColumn('batches', 'status') || ! Schema::hasColumn('batches', 'expiry_date')) {
            return [
                'available' => false,
                'items' => collect(),
                'count' => 0,
                'reason' => 'A "batches" table exists but is missing the expected "status"/"expiry_date" columns.',
            ];
        }

        $items = DB::table('batches')
            ->whereIn('status', ['near_expiry', 'expired'])
            ->orderBy('expiry_date')
            ->limit($limit)
            ->get();

        return [
            'available' => true,
            'items' => $items,
            'count' => DB::table('batches')->whereIn('status', ['near_expiry', 'expired'])->count(),
        ];
    }

    /**
     * Widget 3: Pending POs & Approvals (Features 9 and 22). Not implemented
     * in the codebase yet - see the class doc-block. Expected contract once
     * it is: a `purchase_orders` table with a `status` column whose values
     * include 'submitted', plus whatever column records a budget/threshold
     * escalation (e.g. `requires_approval_role`).
     */
    public function pendingPurchaseOrders(int $limit = 10): array
    {
        if (! Schema::hasTable('purchase_orders') || ! Schema::hasColumn('purchase_orders', 'status')) {
            return [
                'available' => false,
                'items' => collect(),
                'count' => 0,
                'reason' => 'Feature 9 (Purchase Orders) has not been implemented yet - the "purchase_orders" table has no "status" column.',
            ];
        }

        $items = DB::table('purchase_orders')
            ->where('status', 'submitted')
            ->orderByDesc('created_at')
            ->limit($limit)
            ->get();

        return [
            'available' => true,
            'items' => $items,
            'count' => DB::table('purchase_orders')->where('status', 'submitted')->count(),
        ];
    }

    /**
     * Widget 4: Expected Deliveries (Features 9, 10, 11). Half-live: the
     * Warehouse Transfer side (Feature 13) is fully implemented, so
     * in-transit/partially-received transfers are shown for real. The
     * Purchase Order side is not implemented yet (see class doc-block) and
     * degrades to a placeholder.
     */
    public function expectedDeliveries(int $limit = 10): array
    {
        $transfers = Transfer::with(['sourceWarehouse', 'destinationWarehouse'])
            ->whereIn('status', [Transfer::STATUS_IN_TRANSIT, Transfer::STATUS_PARTIALLY_RECEIVED])
            ->latest('dispatched_at')
            ->limit($limit)
            ->get();

        $poAvailable = Schema::hasTable('purchase_orders') && Schema::hasColumn('purchase_orders', 'status');

        $purchaseOrders = collect();
        $poCount = 0;

        if ($poAvailable) {
            $purchaseOrders = DB::table('purchase_orders')
                ->whereIn('status', ['approved', 'partially_received'])
                ->orderByDesc('created_at')
                ->limit($limit)
                ->get();

            $poCount = DB::table('purchase_orders')->whereIn('status', ['approved', 'partially_received'])->count();
        }

        return [
            'available' => true, // the widget itself always renders; the PO section inside it may not
            'transfers' => $transfers,
            'transfers_count' => Transfer::whereIn('status', [Transfer::STATUS_IN_TRANSIT, Transfer::STATUS_PARTIALLY_RECEIVED])->count(),
            'purchase_orders_available' => $poAvailable,
            'purchase_orders' => $purchaseOrders,
            'purchase_orders_count' => $poCount,
            'purchase_orders_reason' => 'Feature 9 (Purchase Orders) has not been implemented yet.',
            'count' => Transfer::whereIn('status', [Transfer::STATUS_IN_TRANSIT, Transfer::STATUS_PARTIALLY_RECEIVED])->count() + $poCount,
        ];
    }

    /**
     * Widget 5: Recent Warehouse Activity (Feature 3). Fully live.
     */
    public function recentActivity(int $limit = self::RECENT_ACTIVITY_LIMIT): array
    {
        $items = StockLedger::with(['product', 'warehouse', 'user'])
            ->latest('created_at')
            ->limit($limit)
            ->get();

        return [
            'available' => true,
            'items' => $items,
            'count' => StockLedger::count(),
        ];
    }
}
