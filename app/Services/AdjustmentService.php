<?php

namespace App\Services;

use App\Models\Control\Adjustment;
use App\Models\Control\Stocktake;
use App\Models\Inventory\Batch;
use App\Models\Inventory\BatchAllocation;
use App\Models\Inventory\StockLedger;
use App\Models\MasterData\Product;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Feature 18: corrects stock after a count, but only once it is approved. */
class AdjustmentService
{
    public function __construct(
        private readonly LedgerService $ledger,
        private readonly StockAvailabilityService $availability,
    ) {}

    /**
     * Ask for approval to correct every difference found by a count.
     *
     * @param  array<int, string|null>  $reasons  stocktake line id => reason
     */
    public function submit(Stocktake $stocktake, array $reasons, int $userId): Adjustment
    {
        return DB::transaction(function () use ($stocktake, $reasons, $userId) {
            // Stops two people submitting the same count at the same moment.
            $locked = Stocktake::whereKey($stocktake->id)->lockForUpdate()->firstOrFail();

            if ($locked->isOpen()) {
                $this->refuse('Complete the count before submitting an adjustment.');
            }

            $alreadySent = $locked->adjustments()
                ->whereIn('status', [Adjustment::STATUS_PENDING, Adjustment::STATUS_APPROVED])
                ->exists();

            if ($alreadySent) {
                $this->refuse('An adjustment for this count is already waiting or approved.');
            }

            $differences = $locked->lines()->orderBy('id')->get()
                ->filter(fn ($line) => $line->variance() !== 0.0);

            if ($differences->isEmpty()) {
                $this->refuse('This count found no differences, so there is nothing to adjust.');
            }

            $lines = [];

            foreach ($differences as $difference) {
                $reason = trim((string) ($reasons[$difference->id] ?? ''));

                if ($reason === '') {
                    $this->refuse('Write a reason for every difference.');
                }

                $lines[] = [
                    'stocktake_line_id' => $difference->id,
                    'quantity' => $difference->variance(),
                    'reason' => $reason,
                ];
            }

            $adjustment = Adjustment::create([
                'stocktake_id' => $locked->id,
                'submitted_by' => $userId,
            ]);

            $adjustment->lines()->createMany($lines);

            AuditLogger::log(
                'inventory', 'adjustment_submitted', $adjustment,
                null,
                ['status' => $adjustment->status, 'lines' => count($lines)],
                "Adjustment #{$adjustment->id} submitted for stocktake #{$locked->id}",
            );

            return $adjustment;
        });
    }

    /** Approve the request and correct the stock. */
    public function approve(Adjustment $adjustment, int $userId, ?string $note = null): Adjustment
    {
        return DB::transaction(function () use ($adjustment, $userId, $note) {
            $locked = $this->lockPending($adjustment, $userId);
            $stocktake = $locked->stocktake;
            $lines = $locked->lines()->with('stocktakeLine')->orderBy('id')->get();

            $this->correctBatches($lines);

            foreach ($lines->groupBy('stocktakeLine.product_id') as $productId => $productLines) {
                $this->correctProduct($locked, $stocktake, (int) $productId, $productLines, $userId);
            }

            return $this->decide($locked, Adjustment::STATUS_APPROVED, $userId, $note);
        });
    }

    /** Turn the request down. Stock stays as it is. */
    public function reject(Adjustment $adjustment, int $userId, string $note): Adjustment
    {
        return DB::transaction(fn () => $this->decide(
            $this->lockPending($adjustment, $userId),
            Adjustment::STATUS_REJECTED,
            $userId,
            $note,
        ));
    }

    /** Change what is left in each counted batch. */
    private function correctBatches(Collection $lines): void
    {
        foreach ($lines->whereNotNull('stocktakeLine.batch_id')->sortBy('stocktakeLine.batch_id') as $line) {
            $batch = Batch::whereKey($line->stocktakeLine->batch_id)->lockForUpdate()->firstOrFail();
            $left = round((float) $batch->quantity_remaining + (float) $line->quantity, 4);

            if ($left < 0) {
                $this->refuse("Batch {$batch->lot_number} was used after the count. Reject this and count again.");
            }

            $batch->quantity_remaining = number_format($left, 4, '.', '');
            $batch->save();
        }
    }

    /** Post one ledger entry for the product's total difference. */
    private function correctProduct(
        Adjustment $adjustment,
        Stocktake $stocktake,
        int $productId,
        Collection $lines,
        int $userId,
    ): void {
        $total = round($lines->sum(fn ($line) => (float) $line->quantity), 4);

        // The batches were wrong but the total was right, so stock stays the same.
        if ($total === 0.0) {
            return;
        }

        if ($total !== round($total)) {
            $this->refuse('The total difference must be a whole number. Reject this and count again.');
        }

        if ($total < 0) {
            $this->ensureCanRemove($productId, $stocktake, (int) -$total);
        }

        $entry = $this->ledger->post(
            productId: $productId,
            warehouseId: $stocktake->warehouse_id,
            type: StockLedger::TYPE_ADJUSTMENT,
            quantity: (int) $total,
            referenceType: 'stock_adjustment',
            referenceId: $adjustment->id,
            userId: $userId,
            locationId: $stocktake->location_id,
            notes: "Adjustment #{$adjustment->id} from stocktake #{$stocktake->id}",
        );

        foreach ($lines as $line) {
            $line->stock_ledger_id = $entry->id;
            $line->save();

            // Lets LedgerService::reverse() undo the batch change as well.
            if ($line->stocktakeLine->batch_id !== null) {
                BatchAllocation::create([
                    'stock_ledger_id' => $entry->id,
                    'batch_id' => $line->stocktakeLine->batch_id,
                    'quantity' => -(float) $line->quantity,
                ]);
            }
        }
    }

    /** Stock may have moved since the count, so check it is still there. */
    private function ensureCanRemove(int $productId, Stocktake $stocktake, int $quantity): void
    {
        $this->availability->ensureRequestIsAllowed(
            productId: $productId,
            warehouseId: $stocktake->warehouse_id,
            requestType: StockAvailabilityCheckResult::REQUEST_TYPE_ISSUE,
            requestedQuantity: $quantity,
        );

        $inPlace = (int) StockLedger::query()
            ->where('product_id', $productId)
            ->where('warehouse_id', $stocktake->warehouse_id)
            ->where('location_id', $stocktake->location_id)
            ->lockForUpdate()
            ->sum('quantity');

        if ($quantity > $inPlace) {
            $sku = Product::whereKey($productId)->value('sku');

            $this->refuse($stocktake->location_id === null
                ? "{$sku}: only {$inPlace} units are outside a storage location. Reject this and count each location instead."
                : "{$sku}: this location now holds only {$inPlace} units. Reject this and count again.");
        }
    }

    private function decide(Adjustment $adjustment, string $status, int $userId, ?string $note): Adjustment
    {
        $adjustment->status = $status;
        $adjustment->decided_by = $userId;
        $adjustment->decided_at = now();
        $adjustment->decision_note = $note;
        $adjustment->save();

        AuditLogger::log(
            'inventory', "adjustment_{$status}", $adjustment,
            ['status' => Adjustment::STATUS_PENDING],
            ['status' => $status, 'note' => $note],
            "Adjustment #{$adjustment->id} {$status}",
        );

        return $adjustment;
    }

    /** Lock the request, and make sure this person may decide on it. */
    private function lockPending(Adjustment $adjustment, int $userId): Adjustment
    {
        $locked = Adjustment::whereKey($adjustment->id)->lockForUpdate()->firstOrFail();

        if (! $locked->isPending()) {
            $this->refuse('This adjustment has already been decided.');
        }

        if ((int) $locked->submitted_by === $userId) {
            $this->refuse('You cannot decide on an adjustment you submitted yourself.');
        }

        return $locked;
    }

    private function refuse(string $message): never
    {
        throw ValidationException::withMessages(['adjustment' => $message]);
    }
}