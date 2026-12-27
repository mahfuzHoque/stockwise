<?php

namespace App\Services;

use App\Models\Inventory\ReorderRule;
use App\Models\Inventory\StockBalance;
use App\Models\Inventory\StockLedger;
use App\Models\Inventory\Transfer;
use App\Models\Inventory\TransferItem;
use App\Models\MasterData\Product;
use App\Models\MasterData\Supplier;
use App\Models\Procurement\PurchaseOrder;
use App\Models\Procurement\PurchaseOrderItem;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Feature 6 - Reorder Planning.
 *
 *   lead-time demand = average daily usage x supplier lead time
 *   reorder point    = minimum level + lead-time demand
 *   suggestion       = maximum level + lead-time demand - available - incoming
 *
 * A product is suggested when available + incoming is at or below the reorder point.
 */
class ReorderPlanningService
{
    // Drafts count as incoming, so accepting a suggestion removes it from the list.
    private const OPEN_ORDER_STATUSES = ['draft', 'submitted', 'approved', 'partially_received'];

    public function __construct(private readonly PurchaseOrderDraftService $drafts) {}

    /** Every planned rule that needs an order, with one option per active supplier. */
    public function suggestions(): Collection
    {
        return ReorderRule::query()
            ->whereNotNull('max_level')
            ->whereHas('product', fn ($query) => $query->active())
            ->whereHas('warehouse', fn ($query) => $query->where('is_active', true))
            ->with(['product', 'warehouse'])
            ->orderBy('warehouse_id')->orderBy('product_id')
            ->get()
            ->map(fn (ReorderRule $rule) => $this->plan($rule))
            ->filter(fn (array $plan) => $plan['needs_order'])
            ->values();
    }

    public function plan(ReorderRule $rule): array
    {
        $available = $this->available($rule);
        $incoming = $this->incoming($rule);
        $dailyUsage = $this->dailyUsage($rule);

        $options = $this->suppliersFor($rule->product)
            ->map(fn (Supplier $supplier) => [
                'supplier' => $supplier,
                'quantity' => $this->quantity($rule, $available + $incoming, $dailyUsage, $supplier->lead_time_days),
            ])
            ->filter(fn (array $option) => $option['quantity'] > 0)
            ->values();

        return [
            'rule' => $rule,
            'available' => $available,
            'incoming' => $incoming,
            'daily_usage' => $dailyUsage,
            'options' => $options,
            // Without a supplier there is no lead time, but the shortage still shows.
            'needs_order' => $options->isNotEmpty()
                || $this->quantity($rule, $available + $incoming, $dailyUsage, 0) > 0,
        ];
    }

    /** Turn one suggestion into a draft PO. The quantity is recalculated here, never read from the form. */
    public function createDraft(ReorderRule $rule, int $supplierId, User $user): PurchaseOrder
    {
        abort_unless($user->canManagePurchaseOrders(), 403);

        return DB::transaction(function () use ($rule, $supplierId, $user) {
            // A double click waits here, then sees the first draft as incoming.
            $locked = ReorderRule::with(['product', 'warehouse'])->lockForUpdate()->findOrFail($rule->id);
            $option = $locked->max_level === null
                ? null
                : $this->plan($locked)['options']->first(fn (array $option) => $option['supplier']->id === $supplierId);

            if (! $option) {
                throw ValidationException::withMessages([
                    'supplier_id' => 'This product no longer needs an order from that supplier. Review the updated list.',
                ]);
            }

            return $this->drafts->save([
                'supplier_id' => $supplierId,
                'warehouse_id' => $locked->warehouse_id,
                'expected_delivery_date' => today()->addDays($option['supplier']->lead_time_days)->toDateString(),
                'quantities' => [$locked->product_id => $option['quantity']],
            ], $user);
        });
    }

    private function quantity(ReorderRule $rule, int $position, float $dailyUsage, int $leadTimeDays): int
    {
        $leadTimeDemand = (int) ceil($dailyUsage * $leadTimeDays);

        return $position <= $rule->min_level + $leadTimeDemand
            ? max(0, $rule->max_level + $leadTimeDemand - $position)
            : 0;
    }

    private function available(ReorderRule $rule): int
    {
        $balance = StockBalance::where('product_id', $rule->product_id)
            ->where('warehouse_id', $rule->warehouse_id)->first();

        return (int) floor($balance?->availableQuantity() ?? 0);
    }

    /** Units still due from open purchase orders and from transfers on the way. */
    private function incoming(ReorderRule $rule): int
    {
        $ordered = PurchaseOrderItem::with('receiptLines')
            ->where('product_id', $rule->product_id)
            ->whereHas('purchaseOrder', fn ($query) => $query
                ->where('warehouse_id', $rule->warehouse_id)
                ->whereIn('status', self::OPEN_ORDER_STATUSES))
            ->get()
            ->sum(fn (PurchaseOrderItem $item) => $item->outstandingQuantity());

        $inTransit = TransferItem::where('product_id', $rule->product_id)
            ->whereHas('transfer', fn ($query) => $query
                ->where('destination_warehouse_id', $rule->warehouse_id)
                ->whereIn('status', [Transfer::STATUS_IN_TRANSIT, Transfer::STATUS_PARTIALLY_RECEIVED]))
            ->get()
            ->sum(fn (TransferItem $item) => (float) $item->outstandingQuantity());

        return $ordered + (int) floor($inTransit);
    }

    private function dailyUsage(ReorderRule $rule): float
    {
        $days = max(1, (int) config('reorder.usage_days'));
        $issued = StockLedger::where('product_id', $rule->product_id)
            ->where('warehouse_id', $rule->warehouse_id)
            ->where('type', StockLedger::TYPE_ISSUE)
            ->where('recorded_at', '>=', now()->subDays($days))
            ->sum('quantity');

        return abs((float) $issued) / $days;
    }

    /** Fastest supplier first, then cheapest. */
    private function suppliersFor(Product $product): Collection
    {
        return $product->suppliers()->active()->get()
            ->sortBy([
                ['lead_time_days', 'asc'],
                fn (Supplier $a, Supplier $b) => (float) $a->pivot->agreed_price <=> (float) $b->pivot->agreed_price,
            ])
            ->values();
    }
}
