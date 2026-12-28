<?php

namespace App\Services;

use App\Models\Inventory\Batch;
use App\Models\MasterData\Product;
use Illuminate\Validation\ValidationException;

/** Feature 16: chooses which batches a stock issue is taken from. */
class AllocationService
{
    /** Quantities have 4 decimals, so we count in whole 1/10000 units. */
    private const UNIT_SCALE = 10000;

    /**
     * Work out the batch picks for an issue. This saves nothing.
     *
     * @return array<int, array{batch: Batch, quantity: float}>
     */
    public function propose(
        Product $product,
        int $warehouseId,
        int $quantity,
        bool $lockForUpdate = false,
    ): array {
        if ($quantity <= 0) {
            throw ValidationException::withMessages([
                'quantity' => 'The quantity must be greater than zero.',
            ]);
        }

        $query = Batch::query()
            ->where('product_id', $product->id)
            ->where('warehouse_id', $warehouseId)
            ->where('quantity_remaining', '>', 0);

        // FEFO: earliest expiry first, and batches with no expiry date last.
        if ($product->allocation_method === Product::ALLOCATION_FEFO) {
            $query->orderByRaw('expiry_date IS NULL')->orderBy('expiry_date');
        }

        // FIFO order. For FEFO, this decides between equal expiry dates.
        $query->orderBy('received_date')->orderBy('id');

        if ($lockForUpdate) {
            $query->lockForUpdate();
        }

        $needed = $quantity * self::UNIT_SCALE;
        $picks = [];

        foreach ($query->get() as $batch) {
            if ($needed === 0) {
                break;
            }

            // Skip expired and quarantined batches.
            if (! $batch->isAllocatable()) {
                continue;
            }

            $remaining = (int) round((float) $batch->quantity_remaining * self::UNIT_SCALE);
            $take = min($remaining, $needed);

            $picks[] = [
                'batch' => $batch,
                'quantity' => $take / self::UNIT_SCALE,
            ];

            $needed -= $take;
        }

        if ($needed > 0) {
            $usable = $quantity - $needed / self::UNIT_SCALE;

            throw ValidationException::withMessages([
                'quantity' => "Only {$usable} can be taken from usable batches, but {$quantity} was requested.",
            ]);
        }

        return $picks;
    }
}