<?php

namespace Tests\Feature;

use Tests\Support\PurchaseOrderTestCase;

class PartialDeliveryTest extends PurchaseOrderTestCase
{
    public function test_cancelling_whats_due_preserves_the_physical_shortage(): void
    {
        $order = $this->draft();
        $bolt = $order->items->firstWhere('product_id', $this->bolt->id);
        $nut = $order->items->firstWhere('product_id', $this->nut->id);
        $this->assertSame(0, $bolt->cancelled_quantity);
        $bolt->setRelation('receiptLines', collect([['quantity' => 1], ['quantity' => 3]]));
        $nut->setRelation('receiptLines', collect([['quantity' => 1]]));

        $this->assertSame(6, $bolt->outstandingQuantity());
        $this->assertSame(7, $bolt->remainingAllowance(10));
        $bolt->cancelled_quantity = 6;
        $this->assertSame(0, $bolt->outstandingQuantity());
        $this->assertSame(0, $bolt->remainingAllowance(10));
        $this->assertSame(4, $bolt->receivedQuantity());
        $this->assertSame('6 missing', $bolt->varianceLabel());
        $this->assertFalse($order->fullyReceived());
    }

    public function test_unused_commitment_is_the_difference_between_rounded_order_and_delivery_totals(): void
    {
        $order = $this->draft();
        $bolt = $order->items->firstWhere('product_id', $this->bolt->id);
        $bolt->setRelation('receiptLines', collect([['quantity' => 4]]));
        // 10 x 1.2345 = 12.35 and 4 x 1.2345 = 4.94, leaving 7.41.
        $this->assertSame('7.41', (string) $bolt->unreceivedAmount());
        $this->assertSame('7.52', (string) $order->unreceivedAmount());

        // Rounding the cancelled unit separately would release one cent too much.
        $bolt->ordered_quantity = 2;
        $bolt->unit_price = '0.1050';
        $bolt->setRelation('receiptLines', collect([['quantity' => 1]]));
        $this->assertSame('0.21', (string) $bolt->lineTotal());
        $this->assertSame('0.10', (string) $bolt->unreceivedAmount());
    }

    public function test_excess_never_offsets_the_unused_value_of_another_product(): void
    {
        $order = $this->draft();
        $bolt = $order->items->firstWhere('product_id', $this->bolt->id);
        $bolt->setRelation('receiptLines', collect([['quantity' => 11]]));
        $this->assertSame('0.00', (string) $bolt->unreceivedAmount());
        $this->assertSame('0.11', (string) $order->unreceivedAmount());
        $this->assertFalse($order->fullyReceived());
    }
}
