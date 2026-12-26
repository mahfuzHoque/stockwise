<?php

namespace App\Services;

use App\Models\Inventory\Alert;
use App\Models\Inventory\ReorderRule;
use App\Models\Inventory\StockBalance;

class AlertService
{
    public function evaluate(int $productId, int $warehouseId): ?Alert
    {
        $rule = ReorderRule::where('product_id', $productId)
            ->where('warehouse_id', $warehouseId)
            ->first();

        if (! $rule) {
            return null;
        }

        $balance = StockBalance::where('product_id', $productId)
            ->where('warehouse_id', $warehouseId)
            ->first();

        $availableExact = $balance ? $balance->availableQuantity() : 0.0;
        $recordedStock = (int) floor($availableExact);

        $activeAlert = Alert::active()
            ->where('product_id', $productId)
            ->where('warehouse_id', $warehouseId)
            ->first();

        if ($availableExact < $rule->min_level) {
            if ($activeAlert) {
                $activeAlert->update([
                    'current_stock' => $recordedStock,
                    'min_level' => $rule->min_level,
                ]);

                return $activeAlert;
            }

            return Alert::create([
                'product_id' => $productId,
                'warehouse_id' => $warehouseId,
                'current_stock' => $recordedStock,
                'min_level' => $rule->min_level,
                'status' => Alert::STATUS_ACTIVE,
                'triggered_at' => now(),
            ]);
        }

        if ($activeAlert) {
            $activeAlert->update([
                'current_stock' => $recordedStock,
                'status' => Alert::STATUS_RESOLVED,
                'resolved_at' => now(),
            ]);

            return $activeAlert;
        }

        return null;
    }

    public function resolveActiveAlertForPair(int $productId, int $warehouseId): void
    {
        $balance = StockBalance::where('product_id', $productId)
            ->where('warehouse_id', $warehouseId)
            ->first();

        $recordedStock = $balance ? (int) floor($balance->availableQuantity()) : 0;

        Alert::active()
            ->where('product_id', $productId)
            ->where('warehouse_id', $warehouseId)
            ->get()
            ->each(function (Alert $alert) use ($recordedStock) {
                $alert->update([
                    'current_stock' => $recordedStock,
                    'status' => Alert::STATUS_RESOLVED,
                    'resolved_at' => now(),
                ]);
            });
    }

    public function alertCounts(): array
    {
        return [
            'active' => Alert::active()->count(),
            'resolved' => Alert::resolved()->count(),
        ];
    }

    public function availableStockByRulePair(iterable $rules): array
    {
        $productIds = [];
        $warehouseIds = [];

        foreach ($rules as $rule) {
            $productIds[] = $rule->product_id;
            $warehouseIds[] = $rule->warehouse_id;
        }

        if ($productIds === [] || $warehouseIds === []) {
            return [];
        }

        $balances = StockBalance::query()
            ->whereIn('product_id', array_unique($productIds))
            ->whereIn('warehouse_id', array_unique($warehouseIds))
            ->get();

        $map = [];

        foreach ($balances as $balance) {
            $key = "{$balance->product_id}:{$balance->warehouse_id}";
            $map[$key] = $balance->availableQuantity();
        }

        return $map;
    }
}
