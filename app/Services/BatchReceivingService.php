<?php

namespace App\Services;

use App\Models\Inventory\Batch;
use App\Models\Inventory\BatchAllocation;
use App\Models\Inventory\StockLedger;
use Illuminate\Validation\ValidationException;

/** Feature 15: turns received goods into a batch. Call it inside a transaction. */
class BatchReceivingService
{
    /**
     * Create the batch for a receipt, or add to it when the same lot
     * arrives again.
     *
     * @param  StockLedger  $entry  the receipt that added these units to stock
     * @param  string|null  $expiryDate  Y-m-d, or null if the product does not expire
     */
    public function record(StockLedger $entry, string $lotNumber, ?string $expiryDate, string $documentRef): Batch
    {
        $batch = Batch::where('product_id', $entry->product_id)
            ->where('warehouse_id', $entry->warehouse_id)
            ->where('lot_number', $lotNumber)
            ->lockForUpdate()
            ->first();

        $before = $batch === null ? null : $this->values($batch);

        if ($batch === null) {
            $batch = new Batch([
                'product_id' => $entry->product_id,
                'warehouse_id' => $entry->warehouse_id,
                'lot_number' => $lotNumber,
                'received_date' => today(),
                'expiry_date' => $expiryDate,
                'quantity_received' => $entry->quantity,
            ]);
        } else {
            $this->ensureSameLot($batch, $expiryDate);
            $batch->quantity_received = $this->add($batch->quantity_received, $entry->quantity);
            $batch->quantity_remaining = $this->add($batch->quantity_remaining, $entry->quantity);
        }

        $batch->status = $batch->computeStatus();
        $batch->save();

        // Below zero because units came in. It lets LedgerService::reverse()
        // take them out of the batch again.
        BatchAllocation::create([
            'stock_ledger_id' => $entry->id,
            'batch_id' => $batch->id,
            'quantity' => -$entry->quantity,
        ]);

        AuditLogger::log(
            'inventory', $before === null ? 'batch_recorded' : 'batch_increased', $batch,
            $before,
            $this->values($batch),
            "{$entry->quantity} units received into batch {$batch->lot_number}",
            $documentRef,
        );

        return $batch;
    }

    private function ensureSameLot(Batch $batch, ?string $expiryDate): void
    {
        if ($batch->expiry_date?->format('Y-m-d') !== $expiryDate) {
            $recorded = $batch->expiry_date?->format('Y-m-d') ?? 'no expiry date';

            throw ValidationException::withMessages([
                'lots' => "Lot {$batch->lot_number} is already recorded with {$recorded}. Check the lot number and expiry date.",
            ]);
        }

        if ($batch->status === Batch::STATUS_QUARANTINED) {
            throw ValidationException::withMessages([
                'lots' => "Lot {$batch->lot_number} is quarantined. Release it on the Batches page first.",
            ]);
        }
    }

    private function add(string $current, int $quantity): string
    {
        return number_format((float) $current + $quantity, 4, '.', '');
    }

    private function values(Batch $batch): array
    {
        return [
            'lot_number' => $batch->lot_number,
            'expiry_date' => $batch->expiry_date?->format('Y-m-d'),
            'quantity' => (float) $batch->quantity_received,
            'status' => $batch->status,
        ];
    }
}