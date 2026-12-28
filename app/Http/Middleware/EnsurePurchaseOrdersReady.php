<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;

class EnsurePurchaseOrdersReady
{
    public function handle(Request $request, Closure $next): Response
    {
        // The original StockWise schema has both tables, but only IDs and timestamps.
        if (! Schema::hasColumns('purchase_orders', [
            'supplier_id', 'warehouse_id', 'created_by', 'status', 'total_amount', 'expected_delivery_date',
            'submitted_by', 'submitted_at', 'budget_id', 'budget_scope_type', 'budget_scope_value',
            'requires_approval_role', 'reviewed_by', 'reviewed_at', 'rejection_reason',
            'finalized_by', 'finalized_at', 'cancellation_reason', 'tolerance_percent',
        ])
            || ! Schema::hasColumns('receivings', ['purchase_order_id', 'received_by', 'delivery_reference'])
            || ! Schema::hasColumns('receiving_items', ['receiving_id', 'purchase_order_item_id', 'quantity', 'stock_ledger_id'])
            || ! Schema::hasColumns('inspections', ['receiving_id', 'quarantined_quantity', 'released_quantity'])
            || ! Schema::hasColumns('purchase_order_items', ['purchase_order_id', 'product_id', 'ordered_quantity', 'unit_price', 'cancelled_quantity'])) {
            return response()->view('purchase-orders.unavailable', [], 503);
        }

        if ($request->routeIs('receiving.*')
            && (! Schema::hasColumns('stock_ledgers', ['type', 'location_id', 'notes', 'unit_cost'])
                || ! Schema::hasTable('reorder_rules') || ! Schema::hasTable('alerts'))) {
            return response()->view('purchase-orders.unavailable', ['ledgerPending' => true], 503);
        }

        return $next($request);
    }
}
