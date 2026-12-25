<?php

namespace App\Services;

use App\Models\Inventory\StockBalance;
use App\Models\Inventory\StockLedger;
use InvalidArgumentException;
use Illuminate\Support\Facades\DB;

/**
 * Feature 3 - Real-Time Inventory Ledger.
 *
 * The single place every stock change in StockWise must go through. Before
 * this service existed, three different controllers
 * (TransferController::dispatch/receive, WarehouseController::addOpeningStock)
 * each wrote to `stock_ledgers` directly, with their own copy-pasted logic -
 * and one of them (dispatch()) had a sign bug (see the Feature 3 migration's
 * doc-block). All three have been refactored to call post() instead.
 *
 * post() does three things atomically:
 *   1. Appends one row to stock_ledgers (the permanent, append-only audit
 *      trail - never updated or deleted, only reversed).
 *   2. Keeps `stock_balances.on_hand` reconciled with the ledger so existing
 *      features that read StockBalance (Transfers, the Warehouse show page)
 *      keep working without changes.
 *   3. Re-evaluates the Feature 5 low-stock alert for that product+warehouse.
 */
class LedgerService
{
    public function __construct(private readonly AlertService $alerts) {}

    /**
     * Post one ledger entry and return it.
     *
     * @throws InvalidArgumentException when $type is unknown, $quantity is
     *         zero, or the sign of $quantity doesn't match the direction
     *         implied by $type (this is what prevents the old sign bug from
     *         ever coming back).
     */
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

    /**
     * Post a reversing entry for an existing ledger row: a new row with the
     * negated quantity, referencing the original. The original row is never
     * touched (append-only).
     *
     * Reversals are always posted as `adjustment` entries, because the
     * original's type (e.g. `receipt`, which must be positive) would reject
     * a negated quantity - an adjustment is allowed to move stock in either
     * direction, which is exactly what a correction is.
     *
     * @throws InvalidArgumentException when the entry is already reversed.
     */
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

            $this->applyToStockBalance($original->product_id, $original->warehouse_id, $original->quantity * -1);

            $this->alerts->evaluate($original->product_id, $original->warehouse_id);

            return $reversal;
        });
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

        // TYPE_ADJUSTMENT: either sign is allowed (a correction can go either way).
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
            throw new \RuntimeException('The stock balance update failed.');
        }
    }
}
