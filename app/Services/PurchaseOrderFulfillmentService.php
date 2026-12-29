<?php

namespace App\Services;

use App\Models\Inventory\StockBalance;
use App\Models\Inventory\StockLedger;
use App\Models\Procurement\Budget;
use App\Models\Procurement\Inspection;
use App\Models\Procurement\PurchaseOrder;
use App\Models\Procurement\PurchaseOrderItem;
use App\Models\Procurement\Receiving;
use App\Models\Procurement\ReceivingItem;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class PurchaseOrderFulfillmentService
{
        public function __construct(
        private readonly LedgerService $ledger,
        private readonly BatchReceivingService $batches,
    ) {}

    public function cancel(PurchaseOrder $order, User $user, string $reason): void
    {
        abort_unless($user->canManagePurchaseOrders(), 403);

        DB::transaction(function () use ($order, $user, $reason) {
            $locked = PurchaseOrder::lockForUpdate()->findOrFail($order->id);
            if (! $locked->canTransitionTo('cancelled') || $locked->receipts()->exists()) {
                throw ValidationException::withMessages(['status' => 'Only unreceived drafts, submitted orders and approved orders can be cancelled.']);
            }

            // Only approval charged a budget. Reverse that same charge, even if
            // the budget period has since ended or another budget is active.
            $this->releaseBudget($locked, $locked->total_amount);

            $locked->cancellation_reason = trim($reason);
            $this->finalize($locked, $user, 'cancelled');
        });
    }

    public function cancelRemainder(PurchaseOrder $order, User $user, string $reason, int $receiptCount): void
    {
        abort_unless($user->canManagePurchaseOrders(), 403);
        $reason = trim($reason);
        if (blank($reason) || mb_strlen($reason) > 1000) {
            throw ValidationException::withMessages(['cancellation_reason' => 'Enter a reason of up to 1000 characters.']);
        }

        DB::transaction(function () use ($order, $user, $reason, $receiptCount) {
            // Receiving locks this same order before it can add another delivery.
            $locked = PurchaseOrder::lockForUpdate()->findOrFail($order->id);
            $locked->load(['items.receiptLines', 'items.inspections', 'receipts']);
            if ($locked->hasHeldUnits()) {
                throw ValidationException::withMessages(['status' => 'Release or reject the quarantined units first.']);
            }
            if (! $locked->canCancelRemainder()) {
                throw ValidationException::withMessages(['status' => 'Only a partially received order with outstanding items can be closed this way.']);
            }
            if ($receiptCount < 1 || $locked->receipts()->count() !== $receiptCount) {
                throw ValidationException::withMessages(['receipt_count' => 'Deliveries changed. Review the updated quantities before confirming.']);
            }

            // Never accept quantities or refund amounts from the browser.
            foreach ($locked->items as $line) {
                $remaining = $line->outstandingQuantity();
                if ($remaining > 0) {
                    $line->cancelled_quantity = $remaining;
                    if (! $line->save()) {
                        throw new RuntimeException('The cancelled quantity could not be recorded.');
                    }
                }
            }

            $this->releaseBudget($locked, (string) $locked->unreceivedAmount());
            $locked->cancellation_reason = $reason;
            $this->finalize($locked, $user, 'closed');
        });
    }

    private function releaseBudget(PurchaseOrder $order, string $amount): void
    {
        if (! in_array($order->status, ['approved', 'partially_received'], true)
            || $order->budget_id === null || Budget::toCents($amount) === 0) {
            return;
        }

        $budget = $order->budget()->lockForUpdate()->firstOrFail();
        $spent = Budget::toCents($budget->spent_amount);
        $charge = Budget::toCents($order->total_amount);
        $release = Budget::toCents($amount);
        if ($spent < $charge || $release < 0 || $release > $charge) {
            throw ValidationException::withMessages(['budget' => 'Check the recorded budget spending before cancelling.']);
        }
        $budget->reverseSpent($amount);
        if (Budget::toCents($budget->spent_amount) !== $spent - $release) {
            throw new RuntimeException('The budget reversal failed.');
        }
    }

    public function close(PurchaseOrder $order, User $user): void
    {
        abort_unless($user->canManagePurchaseOrders(), 403);

        DB::transaction(function () use ($order, $user) {
            $locked = PurchaseOrder::lockForUpdate()->findOrFail($order->id);
            if (! $locked->canTransitionTo('closed') || ! $locked->load('items.receiptLines')->fullyReceived()) {
                throw ValidationException::withMessages(['status' => 'Every line must be fully received before closing.']);
            }
            if ($locked->hasHeldUnits()) {
                throw ValidationException::withMessages(['status' => 'Release or reject the quarantined units first.']);
            }

            $this->finalize($locked, $user, 'closed');
        });
    }

    private function finalize(PurchaseOrder $order, User $user, string $status): void
    {
        $order->transitionTo($status);
        $order->finalized_by = $user->id;
        $order->finalized_at = now();
        if (! $order->save()) {
            throw new RuntimeException('The order could not be finalized.');
        }
    }

    /**
     * Record one delivery. $quantities holds the accepted units per order line;
     * $rejected and $quarantined hold the rest of the inspection result.
     */
    public function receive(
        PurchaseOrder $order,
        User $user,
        string $reference,
        array $quantities,
        array $rejected = [],
        array $quarantined = [],
        array $reasons = [],
        array $lots = [],
        array $expiries = [],
    ): Receiving {
        abort_unless($user->canManageLedger(), 403);

        return DB::transaction(function () use ($order, $user, $reference, $quantities, $rejected, $quarantined, $reasons, $lots, $expiries) {
            // Receipt, cancellation and closure always lock the same parent first.
            $locked = PurchaseOrder::lockForUpdate()->findOrFail($order->id);
            if (! $locked->readyForDelivery()) {
                throw ValidationException::withMessages(['status' => 'Only approved orders with outstanding items can receive goods.']);
            }
            $this->requireActiveWarehouse($locked);

            if ($locked->receipts()->where('delivery_reference', $reference)->exists()) {
                throw ValidationException::withMessages(['delivery_reference' => 'This delivery has already been recorded for this order.']);
            }

            $locked->load(['items.receiptLines', 'items.inspections']);
            $lines = $locked->items->keyBy('id');
            $delivered = $quantities + $rejected + $quarantined;
            if ($delivered === [] || array_diff_key($delivered, $lines->all())) {
                throw ValidationException::withMessages(['quantities' => 'Select lines belonging to this order.']);
            }

            $receipt = $this->createReceipt($locked, $user, $reference);

            foreach ($lines->sortBy('product_id') as $line) {
                if (! isset($delivered[$line->id])) {
                    continue;
                }
                $accepted = (int) ($quantities[$line->id] ?? 0);
                $refused = (int) ($rejected[$line->id] ?? 0);
                $held = (int) ($quarantined[$line->id] ?? 0);
                $reason = trim((string) ($reasons[$line->id] ?? ''));
                $lot = trim((string) ($lots[$line->id] ?? '')) ?: null;
                $expiry = $lot === null ? null : ($expiries[$line->id] ?? null);                

                // Quarantined units may still be accepted, so they use up the
                // allowance too. Rejected units do not: the supplier still owes them.
                $remaining = $line->remainingAllowance($locked->tolerance_percent);
                if (min($accepted, $refused, $held) < 0 || $accepted + $refused + $held < 1 || $accepted + $held > $remaining) {
                    throw ValidationException::withMessages([
                        'quantities' => "Line #{$line->id} can accept at most {$remaining} more units, including the {$locked->tolerance_percent}% allowance.",
                    ]);
                }
                if ($refused + $held > 0 && $reason === '') {
                    throw ValidationException::withMessages([
                        "reasons.{$line->id}" => "Give a reason for the rejected or quarantined units of {$line->product->sku}.",
                    ]);
                }

                if ($accepted > 0) {
                    $this->postAcceptedUnits($receipt, $locked, $line, $accepted, $user, "PO-{$locked->id} delivery {$reference}", $lot, $expiry);
                }

                $inspection = $receipt->inspections()->create([
                    'purchase_order_item_id' => $line->id,
                    'inspected_by' => $user->id,
                    'accepted_quantity' => $accepted,
                    'rejected_quantity' => $refused,
                    'quarantined_quantity' => $held,
                    'reason' => $reason ?: null,
                    'lot_number' => $lot,
                    'expiry_date' => $expiry,                    
                ]);
                AuditLogger::log(
                    'procurement', 'inspected', $inspection, null,
                    ['accepted' => $accepted, 'rejected' => $refused, 'quarantined' => $held],
                    "{$line->product->sku} inspected on delivery {$reference}", "PO-{$locked->id}",
                );
            }

            $this->updateReceiptStatus($locked);

            return $receipt;
        });
    }

    /**
     * Decide on quarantined units once. Released units become accepted stock
     * through a new receipt; the remainder is rejected and never reaches stock.
     */
    public function resolveQuarantine(Inspection $inspection, User $user, int $release, string $note): Inspection
    {
        abort_unless($user->canManageLedger(), 403);

        return DB::transaction(function () use ($inspection, $user, $release, $note) {
            // Lock the order first, in the same sequence as receive().
            $order = PurchaseOrder::lockForUpdate()->findOrFail($inspection->receiving->purchase_order_id);
            $locked = Inspection::lockForUpdate()->findOrFail($inspection->id);
            if ($locked->heldQuantity() === 0) {
                throw ValidationException::withMessages(['release_quantity' => 'These units have already been decided.']);
            }
            if ($release < 0 || $release > $locked->quarantined_quantity) {
                throw ValidationException::withMessages(['release_quantity' => "Release between 0 and {$locked->quarantined_quantity} units."]);
            }

            if ($release > 0) {
                $this->requireActiveWarehouse($order);
                $receipt = $this->createReceipt($order, $user, "QC-{$locked->id}");
                $this->postAcceptedUnits($receipt, $order, $locked->orderItem, $release, $user, "PO-{$order->id} released from quarantine", $locked->lot_number, $locked->expiry_date?->format('Y-m-d'));
                $locked->released_receiving_id = $receipt->id;
            }

            $locked->released_quantity = $release;
            $locked->resolved_by = $user->id;
            $locked->resolved_at = now();
            $locked->resolution_note = trim($note);
            if (! $locked->save()) {
                throw new RuntimeException('The quarantine decision could not be saved.');
            }

            $this->updateReceiptStatus($order);
            AuditLogger::log(
                'procurement', 'quarantine_resolved', $locked,
                ['quarantined' => $locked->quarantined_quantity],
                ['released' => $release, 'rejected' => $locked->quarantined_quantity - $release],
                $locked->resolution_note, "PO-{$order->id}",
            );

            return $locked;
        });
    }

    private function requireActiveWarehouse(PurchaseOrder $order): void
    {
        if (! $order->warehouse()->where('is_active', true)->lockForUpdate()->first()) {
            throw ValidationException::withMessages(['warehouse' => 'The destination warehouse is inactive.']);
        }
    }

    private function createReceipt(PurchaseOrder $order, User $user, string $reference): Receiving
    {
        $receipt = new Receiving;
        $receipt->received_by = $user->id;
        $receipt->delivery_reference = $reference;
        if (! $order->receipts()->save($receipt)) {
            throw new RuntimeException('The delivery could not be saved.');
        }

        return $receipt;
    }

    /** The only place in this service that adds units to stock. */
    private function postAcceptedUnits(
        Receiving $receipt,
        PurchaseOrder $order,
        PurchaseOrderItem $line,
        int $quantity,
        User $user,
        string $notes,
        ?string $lotNumber = null,
        ?string $expiryDate = null,
    ): void {
        $balance = StockBalance::where('warehouse_id', $order->warehouse_id)
            ->where('product_id', $line->product_id)->lockForUpdate()->first();
        if (BigDecimal::of($balance?->on_hand ?? '0')->plus($quantity)->isGreaterThan('99999999.9999')) {
            throw ValidationException::withMessages(['quantities' => 'This delivery exceeds the stock balance limit.']);
        }

        $entry = $this->ledger->post(
            productId: $line->product_id,
            warehouseId: $order->warehouse_id,
            type: StockLedger::TYPE_RECEIPT,
            quantity: $quantity,
            referenceType: 'receiving',
            referenceId: $receipt->id,
            userId: $user->id,
            notes: $notes,
            unitCost: $line->unit_price,
        );

        $item = new ReceivingItem;
        $item->purchase_order_item_id = $line->id;
        $item->quantity = $quantity;
        $item->stock_ledger_id = $entry->id;
        if (! $receipt->items()->save($item)) {
            throw new RuntimeException('The receipt line could not be saved.');
        }
        
        // Feature 15: record the batch for units that came with a lot number.
        if ($lotNumber !== null) {
            $this->batches->record($entry, $lotNumber, $expiryDate, "PO-{$order->id}");
        }
    }

    private function updateReceiptStatus(PurchaseOrder $order): void
    {
        // Further partial deliveries keep the existing status.
        $next = $order->load('items.receiptLines')->fullyReceived() ? 'received' : 'partially_received';
        if ($order->status !== $next) {
            $order->transitionTo($next);
            if (! $order->save()) {
                throw new RuntimeException('The receipt status could not be saved.');
            }
        }
    }
}
