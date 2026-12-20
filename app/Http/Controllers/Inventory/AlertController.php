<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Http\Requests\ReorderRuleRequest;
use App\Models\Inventory\Alert;
use App\Models\Inventory\ReorderRule;
use App\Models\MasterData\Product;
use App\Models\MasterData\Warehouse;
use App\Services\AlertService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Feature 5 - Low-Stock Alerting.
 *
 * Alerts themselves are never created/edited/resolved directly through this
 * controller - that lifecycle belongs entirely to AlertService::evaluate(),
 * called from LedgerService after every stock movement. This controller
 * only lists alerts and manages the ReorderRule thresholds that drive them.
 * Editing a threshold re-runs the evaluation immediately (see rulesStore/
 * rulesUpdate) so the alert list reflects the new limit without waiting for
 * the next stock movement.
 */
class AlertController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->only(['warehouse_id', 'product_id', 'status']);

        $alerts = Alert::query()
            ->when($filters['warehouse_id'] ?? null, fn ($q, $v) => $q->where('warehouse_id', $v))
            ->when($filters['product_id'] ?? null, fn ($q, $v) => $q->where('product_id', $v))
            ->when($filters['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->with(['product:id,sku,name', 'warehouse:id,name'])
            ->latest('triggered_at')
            ->paginate(20)
            ->withQueryString();

        return view('alerts.index', [
            'alerts' => $alerts,
            'filters' => $filters,
            'products' => Product::orderBy('name')->get(['id', 'sku', 'name']),
            'warehouses' => Warehouse::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function rulesIndex(Request $request): View
    {
        $rules = ReorderRule::query()
            ->with(['product:id,sku,name', 'warehouse:id,name'])
            ->orderBy('warehouse_id')
            ->paginate(20)
            ->withQueryString();

        return view('reorder-rules.index', ['rules' => $rules]);
    }

    public function rulesCreate(): View
    {
        return view('reorder-rules.create', [
            'products' => Product::active()->orderBy('name')->get(['id', 'sku', 'name']),
            'warehouses' => Warehouse::where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function rulesStore(ReorderRuleRequest $request, AlertService $alertService): RedirectResponse
    {
        $rule = ReorderRule::create($request->validated());

        $alertService->evaluate($rule->product_id, $rule->warehouse_id);

        return redirect()
            ->route('reorder-rules.index')
            ->with('success', 'Reorder rule created.');
    }

    public function rulesEdit(ReorderRule $reorderRule): View
    {
        return view('reorder-rules.edit', [
            'rule' => $reorderRule,
            'products' => Product::orderBy('name')->get(['id', 'sku', 'name']),
            'warehouses' => Warehouse::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function rulesUpdate(ReorderRuleRequest $request, ReorderRule $reorderRule, AlertService $alertService): RedirectResponse
    {
        $reorderRule->update($request->validated());

        $alertService->evaluate($reorderRule->product_id, $reorderRule->warehouse_id);

        return redirect()
            ->route('reorder-rules.index')
            ->with('success', 'Reorder rule updated.');
    }
}
