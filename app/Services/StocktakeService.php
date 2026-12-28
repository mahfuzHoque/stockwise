<?php

namespace App\Services;

use App\Models\Control\Stocktake;
use App\Models\Inventory\Batch;
use App\Models\Inventory\StockLedger;
use App\Models\MasterData\Warehouse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Feature 17: count sessions. It records differences but never changes stock. */
class StocktakeService
{
    /** Start a session and freeze the system quantities on its count sheet. */
    public function start(int $warehouseId, ?int $locationId, int $userId, ?string $notes = null): Stocktake
    {
        return DB::transaction(function () use ($warehouseId, $locationId, $userId, $notes) {
            // Makes two people starting at the same moment wait for each other.
            Warehouse::whereKey($warehouseId)->lockForUpdate()->firstOrFail();

            $alreadyOpen = Stocktake::where('warehouse_id', $warehouseId)
                ->where('location_id', $locationId)
                ->where('status', Stocktake::STATUS_OPEN)
                ->exists();

            if ($alreadyOpen) {
                throw ValidationException::withMessages([
                    'warehouse_id' => 'A count is already open here. Complete it before starting another.',
                ]);
            }

            $lines = $locationId === null
                ? $this->warehouseLines($warehouseId)
                : $this->locationLines($warehouseId, $locationId);

            if ($lines === []) {
                throw ValidationException::withMessages([
                    'warehouse_id' => 'There is no stock to count here.',
                ]);
            }

            $stocktake = Stocktake::create([
                'warehouse_id' => $warehouseId,
                'location_id' => $locationId,
                'notes' => $notes,
                'started_by' => $userId,
            ]);

            $stocktake->lines()->createMany($lines);

            AuditLogger::log(
                'inventory', 'stocktake_started', $stocktake,
                null,
                ['lines' => count($lines)],
                "Stocktake #{$stocktake->id} started",
            );

            return $stocktake;
        });
    }

    /**
     * Save counted quantities. An empty value means not counted yet.
     *
     * @param  array<int, int|string|null>  $counts  line id => counted quantity
     */
    public function saveCounts(Stocktake $stocktake, array $counts): void
    {
        DB::transaction(function () use ($stocktake, $counts) {
            $open = $this->lockOpen($stocktake);

            foreach ($open->lines()->whereKey(array_keys($counts))->get() as $line) {
                $line->update(['counted_quantity' => $counts[$line->id]]);
            }
        });
    }

    /** Close the session. Every line must be counted first. */
    public function complete(Stocktake $stocktake, int $userId): Stocktake
    {
        return DB::transaction(function () use ($stocktake, $userId) {
            $open = $this->lockOpen($stocktake);
            $lines = $open->lines()->get();
            $missing = $lines->reject->isCounted()->count();

            if ($missing > 0) {
                throw ValidationException::withMessages([
                    'counts' => "{$missing} line(s) are not counted yet. Enter 0 if nothing is there.",
                ]);
            }

            $open->status = Stocktake::STATUS_COMPLETED;
            $open->completed_by = $userId;
            $open->completed_at = now();
            $open->save();

            $differences = $lines->filter(fn ($line) => $line->variance() !== 0.0)->count();

            AuditLogger::log(
                'inventory', 'stocktake_completed', $open,
                ['status' => Stocktake::STATUS_OPEN],
                ['status' => Stocktake::STATUS_COMPLETED, 'differences' => $differences],
                "Stocktake #{$open->id} completed with {$differences} difference(s)",
            );

            return $open;
        });
    }

    /** One line per batch, plus one for stock that is not in any batch. */
    private function warehouseLines(int $warehouseId): array
    {
        $lines = [];
        $inBatches = [];

        $batches = Batch::where('warehouse_id', $warehouseId)
            ->where('quantity_remaining', '>', 0)
            ->orderBy('product_id')
            ->orderBy('id')
            ->get();

        foreach ($batches as $batch) {
            $remaining = (float) $batch->quantity_remaining;
            $inBatches[$batch->product_id] = ($inBatches[$batch->product_id] ?? 0.0) + $remaining;

            $lines[] = [
                'product_id' => $batch->product_id,
                'batch_id' => $batch->id,
                'system_quantity' => $remaining,
            ];
        }

        $onHand = $this->stockPerProduct($warehouseId);

        // This line makes a product's lines add up to its stock on hand. It is
        // below zero when the batches hold more than the ledger says.
        foreach (array_keys($onHand + $inBatches) as $productId) {
            $withoutBatch = round(($onHand[$productId] ?? 0) - ($inBatches[$productId] ?? 0.0), 4);

            if ($withoutBatch != 0) {
                $lines[] = [
                    'product_id' => $productId,
                    'batch_id' => null,
                    'system_quantity' => $withoutBatch,
                ];
            }
        }

        return $lines;
    }

    /** One line per product, because batches do not record a location. */
    private function locationLines(int $warehouseId, int $locationId): array
    {
        $lines = [];

        foreach ($this->stockPerProduct($warehouseId, $locationId) as $productId => $quantity) {
            if ($quantity !== 0) {
                $lines[] = [
                    'product_id' => $productId,
                    'batch_id' => null,
                    'system_quantity' => $quantity,
                ];
            }
        }

        return $lines;
    }

    /** @return array<int, int> product id => stock, added up from the ledger */
    private function stockPerProduct(int $warehouseId, ?int $locationId = null): array
    {
        return StockLedger::query()
            ->where('warehouse_id', $warehouseId)
            ->when($locationId !== null, fn ($query) => $query->where('location_id', $locationId))
            ->groupBy('product_id')
            ->orderBy('product_id')
            ->selectRaw('product_id, SUM(quantity) as units')
            ->pluck('units', 'product_id')
            ->map(fn ($units) => (int) $units)
            ->all();
    }

    /** Lock the session and make sure it can still be changed. */
    private function lockOpen(Stocktake $stocktake): Stocktake
    {
        $locked = Stocktake::whereKey($stocktake->id)->lockForUpdate()->firstOrFail();

        if (! $locked->isOpen()) {
            throw ValidationException::withMessages([
                'counts' => 'This count is completed and cannot be changed.',
            ]);
        }

        return $locked;
    }
}