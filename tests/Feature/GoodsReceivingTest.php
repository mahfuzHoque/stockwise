<?php

namespace Tests\Feature;

use App\Models\Procurement\PurchaseOrder;
use Tests\Support\PurchaseOrderTestCase;

class GoodsReceivingTest extends PurchaseOrderTestCase
{
    public function test_only_new_orders_take_the_configured_tolerance(): void
    {
        config(['procurement.tolerance_percent' => '10']);
        $this->post('/purchase-orders', $this->data() + ['tolerance_percent' => 80])
            ->assertSessionHasNoErrors();
        $order = PurchaseOrder::sole();
        $this->assertSame(10, $order->tolerance_percent);

        config(['procurement.tolerance_percent' => 20]);
        $this->put('/purchase-orders/'.$order->id, $this->data() + ['tolerance_percent' => 95])
            ->assertSessionHasNoErrors();
        $this->assertSame(10, $order->refresh()->tolerance_percent);
        $this->post('/purchase-orders', $this->data())->assertSessionHasNoErrors();
        $this->assertSame(20, $order->newQuery()->latest('id')->firstOrFail()->tolerance_percent);
    }

    public function test_invalid_tolerance_never_allows_an_overage(): void
    {
        foreach ([-1, 'oops', '1.5', '101', true] as $setting) {
            config(['procurement.tolerance_percent' => $setting]);
            $this->assertSame(0, PurchaseOrder::configuredTolerance());
        }
    }

    public function test_variance_and_allowance_use_whole_units_and_cumulative_receipts(): void
    {
        $order = $this->draft();
        $bolt = $order->items->firstWhere('product_id', $this->bolt->id);
        $nut = $order->items->firstWhere('product_id', $this->nut->id);
        $this->assertSame(1, $nut->remainingAllowance(10)); // 1.1 rounds down to 1.
        $this->assertSame(10, $bolt->remainingAllowance(0));

        $bolt->setRelation('receiptLines', collect([['quantity' => 4]]));
        $this->assertSame(-6, $bolt->varianceQuantity());
        $this->assertSame(6, $bolt->outstandingQuantity());
        $this->assertSame(7, $bolt->remainingAllowance(10));

        $bolt->setRelation('receiptLines', collect([['quantity' => 4], ['quantity' => 7]]));
        $this->assertSame(1, $bolt->varianceQuantity());
        $this->assertSame(0, $bolt->outstandingQuantity());
        $this->assertSame(0, $bolt->remainingAllowance(10));
    }
}
