<?php

namespace App\Http\Controllers\Procurement;

use App\Http\Controllers\Controller;
use App\Http\Requests\ReceivePurchaseOrderRequest;
use App\Models\Procurement\PurchaseOrder;
use App\Services\PurchaseOrderFulfillmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class ReceivingController extends Controller
{
    public function index(): View
    {
        $orders = PurchaseOrder::with(['supplier', 'warehouse'])
            ->whereIn('status', ['approved', 'partially_received'])
            ->whereNotNull('reviewed_at')->whereNotNull('reviewed_by')->whereNull('rejection_reason')
            ->orderBy('expected_delivery_date')->orderBy('id')->paginate(15);

        return view('receiving.index', compact('orders'));
    }

    public function create(PurchaseOrder $purchaseOrder): View
    {
        abort_unless($purchaseOrder->readyForDelivery(), 404);

        return view('receiving.create', [
            'order' => $purchaseOrder->load(['warehouse', 'supplier', 'items.product', 'items.receiptLines']),
        ]);
    }

    public function store(ReceivePurchaseOrderRequest $request, PurchaseOrder $purchaseOrder, PurchaseOrderFulfillmentService $orders): RedirectResponse
    {
        $data = $request->validated();
        $receipt = $orders->receive($purchaseOrder, $request->user(), $data['delivery_reference'], $data['quantities']);

        return to_route('receiving.index')->with('success', "Recorded delivery {$receipt->delivery_reference} for PO-{$purchaseOrder->id}.");
    }
}
