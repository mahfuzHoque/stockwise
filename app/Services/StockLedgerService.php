<?php

namespace App\Services;

use App\Models\StockLedger;
use Illuminate\Support\Facades\DB;

class StockLedgerService
{
    /**
     * Post a new immutable entry to the stock ledger.
     */
    public static function postEntry(array $data)
    {
        return DB::transaction(function () use ($data) {
            return StockLedger::create([
                'product_id' => $data['product_id'],
                'warehouse_id' => $data['warehouse_id'],
                'location_id' => $data['location_id'] ?? null,
                'type' => $data['type'], // Receipt, Issue, Transfer-Out, Transfer-In, Adjustment
                'quantity' => $data['quantity'], // Positive for additions, negative or signed depending on type
                'reference_document' => $data['reference_document'] ?? null,
                'user_id' => auth()->id() ?? $data['user_id'] ?? null,
                'notes' => $data['notes'] ?? null,
            ]);
        });
    }

    /**
     * Calculate current stock on hand for a product in a warehouse.
     */
    public static function getStockOnHand($productId, $warehouseId)
    {
        return StockLedger::where('product_id', $productId)
            ->where('warehouse_id', $warehouseId)
            ->sum('quantity');
    }
}