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
        if (! Schema::hasColumns('purchase_orders', ['supplier_id', 'warehouse_id', 'created_by', 'status', 'total_amount', 'expected_delivery_date'])
            || ! Schema::hasColumns('purchase_order_items', ['purchase_order_id', 'product_id', 'ordered_quantity', 'unit_price'])) {
            return response()->view('purchase-orders.unavailable', [], 503);
        }

        return $next($request);
    }
}
