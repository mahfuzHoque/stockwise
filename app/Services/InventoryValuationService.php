<?php

namespace App\Services;

use App\Models\Inventory\StockLedger;
use App\Models\MasterData\Product;
use Carbon\CarbonInterface;

/**
 * Weighted average cost, replayed from the ledger. Used by Feature 24 and
 * written so that Feature 21 (Inventory Valuation) can build on it.
 *
 *   new average = (existing value + received value) / total quantity
 *
 * Only receipts change the average. Issues, transfers and adjustments move
 * units at the average that applies at that moment.
 */
class InventoryValuationService
{
    /** @return array<int, array{average: float, warehouses: array<int, int>}> keyed by product ID */
    public function asOf(CarbonInterface $moment): array
    {
        $listCosts = Product::pluck('unit_cost', 'id');
        $products = [];

        $entries = StockLedger::query()
            ->where('recorded_at', '<=', $moment)
            ->select(['id', 'product_id', 'warehouse_id', 'type', 'quantity', 'unit_cost'])
            ->orderBy('id')->toBase()->cursor();

        foreach ($entries as $entry) {
            $state = $products[$entry->product_id] ?? ['average' => 0.0, 'warehouses' => []];
            $quantity = (int) $entry->quantity;

            if ($entry->type === StockLedger::TYPE_RECEIPT) {
                // Older receipts were stored without a cost, so fall back to
                // the product's own cost, then to the current average.
                $cost = (float) $entry->unit_cost
                    ?: (float) ($listCosts[$entry->product_id] ?? 0)
                    ?: $state['average'];
                $existing = max(0, array_sum($state['warehouses']));
                // Stock with an unknown cost takes the first known cost instead of
                // pulling the average towards zero.
                $state['average'] = $state['average'] > 0
                    ? ($existing * $state['average'] + $quantity * $cost) / ($existing + $quantity)
                    : $cost;
            }

            $state['warehouses'][$entry->warehouse_id] = ($state['warehouses'][$entry->warehouse_id] ?? 0) + $quantity;
            $products[$entry->product_id] = $state;
        }

        return $products;
    }
}
