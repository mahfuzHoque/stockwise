<?php

namespace App\Http\Controllers\Procurement;

use App\Http\Controllers\Controller;
use App\Http\Requests\ResolveQuarantineRequest;
use App\Models\Procurement\Inspection;
use App\Services\PurchaseOrderFulfillmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class InspectionController extends Controller
{
    public function index(): View
    {
        $details = ['orderItem.product', 'receiving.purchaseOrder.supplier', 'receiving.purchaseOrder.warehouse', 'inspector', 'resolver'];

        return view('inspections.index', [
            'pending' => Inspection::pending()->with($details)->oldest('id')->get(),
            'inspections' => Inspection::with($details)->latest('id')->paginate(15),
        ]);
    }

    public function resolve(
        ResolveQuarantineRequest $request,
        Inspection $inspection,
        PurchaseOrderFulfillmentService $orders,
    ): RedirectResponse {
        $data = $request->validated();
        $done = $orders->resolveQuarantine($inspection, $request->user(), (int) $data['release_quantity'], $data['resolution_note']);
        $rejected = $done->quarantined_quantity - $done->released_quantity;

        return to_route('inspections.index')
            ->with('status', "Released {$done->released_quantity} units to stock and rejected {$rejected}.");
    }
}
