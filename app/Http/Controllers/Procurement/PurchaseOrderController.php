<?php

namespace App\Http\Controllers\Procurement;

use App\Http\Controllers\Controller;
use App\Http\Requests\PurchaseOrderDraftRequest;
use App\Models\MasterData\Supplier;
use App\Models\MasterData\Warehouse;
use App\Models\Procurement\PurchaseOrder;
use App\Services\PurchaseOrderDraftService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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

    public function show(PurchaseOrder $purchaseOrder): View
    {
        $purchaseOrder->load(['supplier', 'warehouse', 'creator', 'items.product']);

        return view('purchase-orders.show', ['order' => $purchaseOrder]);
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

    private function form(PurchaseOrder $order, ?Supplier $supplier): View
    {
        $warehouses = Warehouse::where('is_active', true)->orderBy('name')->get();
        $products = $supplier?->products()->active()->get() ?? collect();
        $lines = $order->exists ? $order->items->keyBy('product_id') : collect();
        $removed = $lines->keys()->diff($products->pluck('id'))->count();

        return view('purchase-orders.form', compact('order', 'supplier', 'warehouses', 'products', 'lines', 'removed'));
    }
}
