<?php

namespace App\Http\Controllers\Procurement;

use App\Http\Controllers\Controller;
use App\Http\Requests\ReceivePurchaseOrderRequest;
use App\Models\Procurement\PurchaseOrder;
use App\Models\Procurement\Receiving;
use App\Services\PurchaseOrderFulfillmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ReceivingController extends Controller
{
    public function index(Request $request): View
    {
        $orders = PurchaseOrder::with(['supplier', 'warehouse'])
            ->whereIn('status', ['approved', 'partially_received'])
            ->whereNotNull('reviewed_at')->whereNotNull('reviewed_by')->whereNull('rejection_reason')
            ->orderBy('expected_delivery_date')->orderBy('id')->paginate(15);

        // Completed orders leave the queue. Show the person who posted the
        // delivery its line variances once, including any accepted excess.
        $receiptId = $request->session()->get('last_receipt_id');
        $receipt = $receiptId ? Receiving::with(['purchaseOrder.items.product', 'purchaseOrder.items.receiptLines'])
            ->where('received_by', $request->user()->id)->find($receiptId) : null;

        return view('receiving.index', compact('orders', 'receipt'));
    }

    public function create(PurchaseOrder $purchaseOrder): View
    {
        abort_unless($purchaseOrder->readyForDelivery(), 404);

        return view('receiving.create', [
            'order' => $purchaseOrder->load(['warehouse', 'supplier', 'items.product', 'items.receiptLines', 'items.inspections']),
        ]);
    }

    public function store(ReceivePurchaseOrderRequest $request, PurchaseOrder $purchaseOrder, PurchaseOrderFulfillmentService $orders): RedirectResponse
    {
        $data = $request->validated();
        $receipt = $orders->receive(
            $purchaseOrder,
            $request->user(),
            $data['delivery_reference'],
            $data['quantities'] ?? [],
            $data['rejected'] ?? [],
            $data['quarantined'] ?? [],
            $data['reasons'] ?? [],
            $data['lots'] ?? [],
            $data['expiries'] ?? [],
        );

        return to_route('receiving.index')
            ->with('last_receipt_id', $receipt->id)
            ->with('success', "Recorded delivery {$receipt->delivery_reference} for PO-{$purchaseOrder->id}.");
    }
}
