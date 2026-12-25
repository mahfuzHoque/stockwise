<?php

namespace App\Services;

use App\Models\MasterData\Supplier;
use App\Models\MasterData\Warehouse;
use App\Models\Procurement\PurchaseOrder;
use App\Models\Procurement\PurchaseOrderItem;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PurchaseOrderDraftService
{
    public function save(array $data, User $user, ?PurchaseOrder $draft = null): PurchaseOrder
    {
        return DB::transaction(function () use ($data, $user, $draft) {
            // Reload under lock in case someone submitted the order while the form was open.
            $order = $draft
                ? PurchaseOrder::lockForUpdate()->findOrFail($draft->id)
                : new PurchaseOrder;

            if (! $order->isDraft()) {
                throw ValidationException::withMessages(['status' => 'Only a draft can be edited.']);
            }

            $supplier = Supplier::active()->lockForUpdate()->find($data['supplier_id']);
            if (! $supplier || ($draft && (int) $order->supplier_id !== $supplier->id)) {
                throw ValidationException::withMessages(['supplier_id' => 'Choose an active supplier. An existing order cannot switch suppliers.']);
            }

            $warehouse = Warehouse::where('is_active', true)->lockForUpdate()->find($data['warehouse_id']);
            if (! $warehouse) {
                throw ValidationException::withMessages(['warehouse_id' => 'Choose an active warehouse.']);
            }

            $products = $supplier->products()->active()
                ->whereKey(array_keys($data['quantities']))
                ->lockForUpdate()->get()->keyBy('id');
            $existing = $draft ? $order->items()->get()->keyBy('product_id') : collect();
            $total = BigDecimal::zero();
            $items = [];

            foreach ($data['quantities'] as $id => $quantity) {
                $product = $products->get($id);
                if (! $product) {
                    throw ValidationException::withMessages(['quantities' => 'Only active products linked to this supplier can be ordered.']);
                }

                // Keep the original quote on existing lines. Never accept a price from the form.
                $item = $existing->get($id) ?? new PurchaseOrderItem;
                $item->product_id = $product->id;
                $item->unit_price ??= $product->pivot->agreed_price;
                $item->ordered_quantity = $quantity;
                $amount = $item->lineTotal();
                if (! $amount->isPositive()) {
                    throw ValidationException::withMessages(['quantities' => 'Each line must total at least one cent.']);
                }
                $total = $total->plus($amount);
                $items[] = $item;
            }

            if ($total->isGreaterThan('999999999999.99')) {
                throw ValidationException::withMessages(['quantities' => 'The total exceeds the supported budget amount.']);
            }

            if (! $order->exists) {
                $order->tolerance_percent = PurchaseOrder::configuredTolerance();
            }
            $order->created_by ??= $user->id;
            $order->supplier_id = $supplier->id;
            $order->warehouse_id = $warehouse->id;
            $order->expected_delivery_date = $data['expected_delivery_date'] ?? null;
            $order->total_amount = (string) $total;
            if (! $order->save()) {
                throw new \RuntimeException('The purchase order could not be saved.');
            }

            if ($draft) {
                $order->items()->whereNotIn('product_id', array_keys($data['quantities']))->delete();
            }
            foreach ($items as $item) {
                if (! $order->items()->save($item)) {
                    throw new \RuntimeException('A purchase order line could not be saved.');
                }
            }

            return $order;
        });
    }
}
