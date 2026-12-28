<?php

namespace App\Services;

use App\Models\Inventory\Batch;
use App\Models\Inventory\BatchAllocation;
use App\Models\Inventory\StockLedger;
use App\Models\MasterData\Product;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Feature 16: chooses which batches a stock issue is taken from. */
class AllocationService
{
    /** Quantities have 4 decimals, so we count in whole 1/10000 units. */
    private const UNIT_SCALE = 10000;

    public function __construct(private readonly LedgerService $ledger) {}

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

    /**
     * A short code for a set of picks. It changes if any batch, quantity
     * or remaining amount changes, so an old preview can be detected.
     */
    public function fingerprint(array $picks): string
    {
        $parts = array_map(fn (array $pick) => implode(':', [
            $pick['batch']->id,
            number_format($pick['quantity'], 4, '.', ''),
            $pick['batch']->quantity_remaining,
        ]), $picks);

        return hash('sha256', implode('|', $parts));
    }

    /** Issue the stock using the picks the user saw in the preview. */
    public function issue(
        Product $product,
        int $warehouseId,
        int $quantity,
        int $userId,
        string $previewFingerprint,
        ?string $notes = null,
    ): StockLedger {
        return DB::transaction(function () use (
            $product, $warehouseId, $quantity, $userId, $previewFingerprint, $notes,
        ) {
            $picks = $this->propose($product, $warehouseId, $quantity, lockForUpdate: true);

            if (! hash_equals($this->fingerprint($picks), $previewFingerprint)) {
                throw ValidationException::withMessages([
                    'quantity' => 'The batches changed since the preview. Please preview again.',
                ]);
            }

            // This also checks the available stock and updates the balance.
            $entry = $this->ledger->post(
                productId: $product->id,
                warehouseId: $warehouseId,
                type: StockLedger::TYPE_ISSUE,
                quantity: -$quantity,
                referenceType: null,
                referenceId: null,
                userId: $userId,
                notes: $notes,
            );

            $used = [];

            foreach ($picks as $pick) {
                $batch = $pick['batch'];

                BatchAllocation::create([
                    'stock_ledger_id' => $entry->id,
                    'batch_id' => $batch->id,
                    'quantity' => $pick['quantity'],
                ]);

                $left = (float) $batch->quantity_remaining - $pick['quantity'];
                $batch->quantity_remaining = number_format($left, 4, '.', '');
                $batch->save();

                $used[$batch->lot_number] = $pick['quantity'];
            }

            AuditLogger::log(
                'inventory', 'stock_issued', $entry,
                null,
                [
                    'method' => $product->allocation_method,
                    'quantity' => $quantity,
                    'batches' => $used,
                ],
                "Issued {$quantity} of {$product->sku} from ".count($used).' batch(es)',
            );

            return $entry;
        });
    }
}