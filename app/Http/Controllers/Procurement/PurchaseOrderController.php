<?php

namespace App\Http\Controllers\Procurement;

use App\Http\Controllers\Controller;
use App\Http\Requests\PurchaseOrderDraftRequest;
use App\Models\MasterData\Supplier;
use App\Models\MasterData\Warehouse;
use App\Models\Procurement\Budget;
use App\Models\Procurement\PurchaseOrder;
use App\Services\PurchaseOrderDraftService;
use App\Services\PurchaseOrderFulfillmentService;
use App\Services\PurchaseOrderReviewService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PurchaseOrderController extends Controller
{
    public function index(): View
    {
        $orders = PurchaseOrder::with(['supplier', 'warehouse'])->withCount('items')
            ->latest('id')->paginate(15);

        return view('purchase-orders.index', compact('orders'));
    }

    public function create(Request $request): View
    {
        $suppliers = Supplier::active()->orderBy('name')->get();
        $supplier = $suppliers->find($request->integer('supplier_id'));

        return $this->form(new PurchaseOrder, $supplier)->with('suppliers', $suppliers);
    }

    public function store(PurchaseOrderDraftRequest $request, PurchaseOrderDraftService $drafts): RedirectResponse
    {
        $order = $drafts->save($request->validated(), $request->user());

        return to_route('purchase-orders.show', $order)->with('success', 'Draft created.');
    }

    public function show(PurchaseOrder $purchaseOrder, PurchaseOrderReviewService $reviews): View
    {
        $purchaseOrder->load([
            'supplier', 'warehouse', 'creator', 'items.product', 'items.receiptLines', 'items.inspections',
            'submitter', 'reviewer', 'budget', 'finalizedBy', 'receipts.receiver', 'receipts.items.orderItem.product',
            'receipts.inspections.orderItem.product',
        ]);
        $budgets = $purchaseOrder->isDraft() && auth()->user()->canManagePurchaseOrders()
            ? Budget::active()->coveringDate(today())->orderBy('scope_value')->get()
            : collect();

        return view('purchase-orders.show', [
            'order' => $purchaseOrder,
            'budgets' => $budgets,
            'approvalProblem' => $reviews->approvalProblem($purchaseOrder, auth()->user()),
        ]);
    }

    public function edit(PurchaseOrder $purchaseOrder): View
    {
        abort_unless($purchaseOrder->isDraft(), 409, 'Only a draft can be edited.');

        return $this->form($purchaseOrder, $purchaseOrder->supplier);
    }

    public function update(PurchaseOrderDraftRequest $request, PurchaseOrder $purchaseOrder, PurchaseOrderDraftService $drafts): RedirectResponse
    {
        $order = $drafts->save($request->validated(), $request->user(), $purchaseOrder);

        return to_route('purchase-orders.show', $order)->with('success', 'Draft updated.');
    }

    public function submit(Request $request, PurchaseOrder $purchaseOrder, PurchaseOrderReviewService $reviews): RedirectResponse
    {
        $data = $request->validate([
            'scope_type' => ['required', Rule::in(Budget::SCOPE_TYPES)],
            'scope_value' => ['required', 'string', 'max:255'],
        ]);
        $reviews->submit($purchaseOrder, $request->user(), $data['scope_type'], $data['scope_value']);

        return to_route('purchase-orders.show', $purchaseOrder)->with('success', 'Order submitted for approval.');
    }

    public function approve(Request $request, PurchaseOrder $purchaseOrder, PurchaseOrderReviewService $reviews): RedirectResponse
    {
        $reviews->approve($purchaseOrder, $request->user());

        return to_route('purchase-orders.show', $purchaseOrder)->with('success', 'Purchase order approved.');
    }

    public function reject(Request $request, PurchaseOrder $purchaseOrder, PurchaseOrderReviewService $reviews): RedirectResponse
    {
        $data = $request->validate(['rejection_reason' => ['required', 'string', 'max:1000']]);
        $reviews->reject($purchaseOrder, $request->user(), $data['rejection_reason']);

        return to_route('purchase-orders.show', $purchaseOrder)->with('success', 'Purchase order rejected.');
    }

    public function cancel(Request $request, PurchaseOrder $purchaseOrder, PurchaseOrderFulfillmentService $orders): RedirectResponse
    {
        $data = $request->validate(['cancellation_reason' => ['required', 'string', 'max:1000']]);
        $orders->cancel($purchaseOrder, $request->user(), $data['cancellation_reason']);

        return to_route('purchase-orders.show', $purchaseOrder)->with('success', 'Purchase order cancelled.');
    }

    public function cancelRemainder(Request $request, PurchaseOrder $purchaseOrder, PurchaseOrderFulfillmentService $orders): RedirectResponse
    {
        $data = $request->validate([
            'cancellation_reason' => ['required', 'string', 'max:1000'],
            'receipt_count' => ['required', 'integer', 'min:1'],
        ]);
        $orders->cancelRemainder($purchaseOrder, $request->user(), $data['cancellation_reason'], (int) $data['receipt_count']);

        return to_route('purchase-orders.show', $purchaseOrder)->with('success', 'Outstanding quantities cancelled. Purchase order closed.');
    }

    public function close(Request $request, PurchaseOrder $purchaseOrder, PurchaseOrderFulfillmentService $orders): RedirectResponse
    {
        $orders->close($purchaseOrder, $request->user());

        return to_route('purchase-orders.show', $purchaseOrder)->with('success', 'Purchase order closed.');
    }

    private function form(PurchaseOrder $order, ?Supplier $supplier): View
    {
        $warehouses = Warehouse::where('is_active', true)->orderBy('name')->get();
        $products = $supplier?->products()->active()->get() ?? collect();
        $lines = $order->exists ? $order->items->keyBy('product_id') : collect();
        $removed = $lines->keys()->diff($products->pluck('id'))->count();

        return view('purchase-orders.form', compact('order', 'supplier', 'warehouses', 'products', 'lines', 'removed'));
    }
}
