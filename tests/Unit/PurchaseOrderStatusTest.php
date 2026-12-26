<?php

namespace Tests\Unit;

use App\Models\Procurement\PurchaseOrder;
use DomainException;
use PHPUnit\Framework\TestCase;

class PurchaseOrderStatusTest extends TestCase
{
    // No Laravel application, database connection or migrations are needed.
    public function test_a_new_order_starts_as_a_draft(): void
    {
        $order = new PurchaseOrder();

        $this->assertSame('draft', $order->status);
        $this->assertFalse($order->canReceive());
    }

    public function test_approval_cannot_skip_submission(): void
    {
        $order = new PurchaseOrder();

        $this->expectException(DomainException::class);
        $order->transitionTo('approved');
    }

    public function test_rejection_prevents_receipt_and_approval(): void
    {
        $order = new PurchaseOrder();
        $order->transitionTo('submitted');
        $this->assertFalse($order->canReceive());
        $order->transitionTo('rejected');

        $this->assertFalse($order->canReceive());
        $this->assertFalse($order->canTransitionTo('approved'));
    }

    public function test_approved_order_can_receive_in_one_delivery_and_close(): void
    {
        $order = new PurchaseOrder();
        $order->transitionTo('submitted');
        $order->transitionTo('approved');
        $this->assertTrue($order->canReceive());
        $this->assertFalse($order->canTransitionTo('closed'));

        $order->transitionTo('received');
        $this->assertFalse($order->canReceive());
        $order->transitionTo('closed');
        $this->assertSame('closed', $order->status);
        $this->assertFalse($order->canTransitionTo('draft'));
    }

    public function test_a_partial_delivery_keeps_the_order_open_for_more_goods(): void
    {
        $order = new PurchaseOrder();
        $order->transitionTo('submitted');
        $order->transitionTo('approved');
        $order->transitionTo('partially_received');

        $this->assertTrue($order->canReceive());
        $this->assertFalse($order->canTransitionTo('closed'));
        $order->transitionTo('received');
        $this->assertFalse($order->canReceive());
    }

    public function test_cancellation_before_receipt_blocks_further_changes(): void
    {
        foreach ([[], ['submitted'], ['submitted', 'approved']] as $path) {
            $order = new PurchaseOrder();
            foreach ($path as $status) {
                $order->transitionTo($status);
            }
            $order->transitionTo('cancelled');
            $this->assertFalse($order->canReceive());
            $this->assertFalse($order->canTransitionTo('submitted'));
        }
    }

    public function test_unknown_or_repeated_status_is_rejected(): void
    {
        $order = new PurchaseOrder();
        $this->assertFalse($order->canTransitionTo('unknown'));
        $order->transitionTo('submitted');
        $this->assertFalse($order->canTransitionTo('submitted'));
    }
}
