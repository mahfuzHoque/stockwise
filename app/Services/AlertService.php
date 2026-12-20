<?php

namespace App\Services;

use App\Models\Inventory\Alert;
use App\Models\Inventory\ReorderRule;
use App\Models\Inventory\StockBalance;

/**
 * Feature 5 - Low-Stock Alerting.
 *
 * Called automatically by LedgerService::post()/reverse() after every stock
 * movement, and also by AlertController whenever a ReorderRule's min_level
 * is created or changed (so lowering/raising a threshold reflects
 * immediately instead of waiting for the next stock movement).
 *
 * "Available stock" here matches the definition StockBalance and
 * TransferController already use elsewhere in this codebase:
 * on_hand - reserved - allocated (see StockBalance::availableQuantity()).
 * This is deliberately different from Feature 3's "stock on hand" (the raw
 * ledger sum): a product can be physically on the shelf but already
 * reserved for a pending transfer, in which case it should still count as
 * low stock for reordering purposes.
 */
class AlertService
{
    public function evaluate(int $productId, int $warehouseId): ?Alert
    {
        $rule = ReorderRule::where('product_id', $productId)
            ->where('warehouse_id', $warehouseId)
            ->first();

        // No threshold configured for this pair: nothing to monitor.
        if (! $rule) {
            return null;
        }

        $balance = StockBalance::where('product_id', $productId)
            ->where('warehouse_id', $warehouseId)
            ->first();

        $available = $balance ? (int) round($balance->availableQuantity()) : 0;

        $activeAlert = Alert::active()
            ->where('product_id', $productId)
            ->where('warehouse_id', $warehouseId)
            ->first();

        if ($available < $rule->min_level) {
            if ($activeAlert) {
                // Same breach, stock moved further: update, don't duplicate.
                $activeAlert->update(['current_stock' => $available, 'min_level' => $rule->min_level]);

                return $activeAlert;
            }

            return Alert::create([
                'product_id' => $productId,
                'warehouse_id' => $warehouseId,
                'current_stock' => $available,
                'min_level' => $rule->min_level,
                'status' => Alert::STATUS_ACTIVE,
                'triggered_at' => now(),
            ]);
        }

        // Stock has recovered: auto-resolve any open alert.
        if ($activeAlert) {
            $activeAlert->update([
                'current_stock' => $available,
                'status' => Alert::STATUS_RESOLVED,
                'resolved_at' => now(),
            ]);

            return $activeAlert;
        }

        return null;
    }
}
