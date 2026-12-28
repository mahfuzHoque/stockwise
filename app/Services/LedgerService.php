<?php

namespace App\Services;

use App\Models\Inventory\Batch;
use App\Models\Inventory\BatchAllocation;
use App\Models\Inventory\StockBalance;
use App\Models\Inventory\StockLedger;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

class LedgerService
{
    private readonly StockAvailabilityService $availability;

    public function __construct(
        private readonly AlertService $alerts,
        ?StockAvailabilityService $availability = null,
    ) {
        $this->availability = $availability ?? new StockAvailabilityService;
    }

    public function post(
        int $productId,
        int $warehouseId,
        string $type,
        int $quantity,
        ?string $referenceType,
        ?int $referenceId,
        int $userId,
        ?int $locationId = null,
        ?string $notes = null,
        ?string $unitCost = null,
    ): StockLedger {
        if (! in_array($type, StockLedger::TYPES, true)) {
            throw new InvalidArgumentException("Unknown ledger entry type [{$type}].");
        }

        if ($quantity === 0) {
            throw new InvalidArgumentException('Ledger quantity must not be zero.');
        }

        $this->assertSignMatchesType($type, $quantity);

        return DB::transaction(function () use (
            $productId,
            $warehouseId,
            $type,
            $quantity,
            $referenceType,
            $referenceId,
            $userId,
            $locationId,
            $notes,
            $unitCost,
        ) {
            $this->enforceAvailabilityForOutboundMovement($productId, $warehouseId, $type, $quantity);

            $ledger = StockLedger::create([
                'product_id' => $productId,
                'warehouse_id' => $warehouseId,
                'location_id' => $locationId,
                'type' => $type,
                'quantity' => $quantity,
                'unit_cost' => $unitCost ?? '0.0000',
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'notes' => $notes,
                'user_id' => $userId,
                'recorded_at' => now(),
            ]);

            $this->applyToStockBalance($productId, $warehouseId, $quantity);

            $this->alerts->evaluate($productId, $warehouseId);

            return $ledger;
        });
    }

    public function reverse(int $ledgerId, int $userId, ?string $notes = null): StockLedger
    {
        return DB::transaction(function () use ($ledgerId, $userId, $notes) {
            $original = StockLedger::whereKey($ledgerId)->lockForUpdate()->firstOrFail();

            if ($original->hasBeenReversed()) {
                throw new InvalidArgumentException("Ledger entry #{$ledgerId} has already been reversed.");
            }

            $reversalNotes = trim('Reversal of ledger entry #'.$original->id.($notes ? " - {$notes}" : ''));

            $reversal = StockLedger::create([
                'product_id' => $original->product_id,
                'warehouse_id' => $original->warehouse_id,
                'location_id' => $original->location_id,
                'type' => StockLedger::TYPE_ADJUSTMENT,
                'quantity' => $original->quantity * -1,
                'reference_type' => 'ledger_reversal',
                'reference_id' => $original->id,
                'notes' => $reversalNotes,
                'user_id' => $userId,
                'recorded_at' => now(),
            ]);


            // Feature 16: give the quantities back to the batches they came from.
            $allocations = BatchAllocation::where('stock_ledger_id', $original->id)
                ->orderBy('batch_id')
                ->get();

            foreach ($allocations as $allocation) {
                $batch = Batch::whereKey($allocation->batch_id)->lockForUpdate()->firstOrFail();
                $restored = (float) $batch->quantity_remaining + (float) $allocation->quantity;
                $batch->quantity_remaining = number_format($restored, 4, '.', '');
                $batch->save();
            }

            
            $this->applyToStockBalance($original->product_id, $original->warehouse_id, $original->quantity * -1);

            $this->alerts->evaluate($original->product_id, $original->warehouse_id);

            return $reversal;
        });
    }

    private function enforceAvailabilityForOutboundMovement(
        int $productId,
        int $warehouseId,
        string $type,
        int $quantity,
    ): void {
        $requestType = match ($type) {
            StockLedger::TYPE_ISSUE => StockAvailabilityCheckResult::REQUEST_TYPE_ISSUE,
            StockLedger::TYPE_TRANSFER_OUT => StockAvailabilityCheckResult::REQUEST_TYPE_TRANSFER,
            default => null,
        };

        if ($requestType === null) {
            return;
        }

        $this->availability->ensureRequestIsAllowed(
            productId: $productId,
            warehouseId: $warehouseId,
            requestType: $requestType,
            requestedQuantity: abs($quantity),
            lockForUpdate: true,
        );
    }

    private function assertSignMatchesType(string $type, int $quantity): void
    {
        $mustBePositive = in_array($type, [StockLedger::TYPE_RECEIPT, StockLedger::TYPE_TRANSFER_IN], true);
        $mustBeNegative = in_array($type, [StockLedger::TYPE_ISSUE, StockLedger::TYPE_TRANSFER_OUT], true);

        if ($mustBePositive && $quantity < 0) {
            throw new InvalidArgumentException("Ledger type [{$type}] requires a positive quantity (incoming stock).");
        }

        if ($mustBeNegative && $quantity > 0) {
            throw new InvalidArgumentException("Ledger type [{$type}] requires a negative quantity (outgoing stock).");
        }
    }

    private function applyToStockBalance(int $productId, int $warehouseId, int $delta): void
    {
        $balance = StockBalance::where('product_id', $productId)
            ->where('warehouse_id', $warehouseId)
            ->lockForUpdate()
            ->first();

        if (! $balance) {
            $balance = StockBalance::create([
                'product_id' => $productId,
                'warehouse_id' => $warehouseId,
                'on_hand' => 0,
                'reserved' => 0,
                'allocated' => 0,
            ]);
        }

        $balance->on_hand = (float) $balance->on_hand + $delta;
        if (! $balance->save()) {
            throw new RuntimeException('The stock balance update failed.');
        }
    }
}
