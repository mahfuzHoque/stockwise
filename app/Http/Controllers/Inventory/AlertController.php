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

class AlertController extends Controller
{
    public function index(Request $request, AlertService $alertService): View
    {
        $filters = $request->only(['warehouse_id', 'product_id', 'status']);

        $alerts = Alert::query()
            ->when($filters['warehouse_id'] ?? null, fn ($query, $warehouseId) => $query->where('warehouse_id', $warehouseId))
            ->when($filters['product_id'] ?? null, fn ($query, $productId) => $query->where('product_id', $productId))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->with(['product:id,sku,name', 'warehouse:id,code,name'])
            ->latest('triggered_at')
            ->paginate(20)
            ->withQueryString();

        return view('alerts.index', [
            'alerts' => $alerts,
            'counts' => $alertService->alertCounts(),
            'filters' => $filters,
            'products' => Product::orderBy('name')->get(['id', 'sku', 'name']),
            'warehouses' => Warehouse::orderBy('name')->get(['id', 'code', 'name']),
        ]);
    }

    public function rulesIndex(AlertService $alertService): View
    {
        $rules = ReorderRule::query()
            ->with(['product:id,sku,name', 'warehouse:id,code,name'])
            ->orderBy('warehouse_id')
            ->orderBy('product_id')
            ->paginate(20)
            ->withQueryString();

        return view('reorder-rules.index', [
            'rules' => $rules,
            'availableByPair' => $alertService->availableStockByRulePair($rules->items()),
        ]);
    }

    public function rulesCreate(): View
    {
        return view('reorder-rules.create', [
            'rule' => new ReorderRule,
            'products' => Product::active()->orderBy('name')->get(['id', 'sku', 'name']),
            'warehouses' => Warehouse::where('is_active', true)->orderBy('name')->get(['id', 'code', 'name']),
        ]);
    }

    public function rulesStore(ReorderRuleRequest $request, AlertService $alertService): RedirectResponse
    {
        $rule = ReorderRule::create($request->validated());

        $alertService->evaluate($rule->product_id, $rule->warehouse_id);

        return redirect()
            ->route('reorder-rules.index')
            ->with('status', 'Reorder rule created.');
    }

    public function rulesEdit(ReorderRule $reorderRule): View
    {
        return view('reorder-rules.edit', [
            'rule' => $reorderRule,
            'products' => Product::orderBy('name')->get(['id', 'sku', 'name']),
            'warehouses' => Warehouse::orderBy('name')->get(['id', 'code', 'name']),
        ]);
    }

    public function rulesUpdate(
        ReorderRuleRequest $request,
        ReorderRule $reorderRule,
        AlertService $alertService,
    ): RedirectResponse {
        $previousProductId = $reorderRule->product_id;
        $previousWarehouseId = $reorderRule->warehouse_id;

        $reorderRule->update($request->validated());

        if ($previousProductId !== $reorderRule->product_id || $previousWarehouseId !== $reorderRule->warehouse_id) {
            $alertService->resolveActiveAlertForPair($previousProductId, $previousWarehouseId);
        }

        $alertService->evaluate($reorderRule->product_id, $reorderRule->warehouse_id);

        return redirect()
            ->route('reorder-rules.index')
            ->with('status', 'Reorder rule updated.');
    }

    public function rulesDestroy(ReorderRule $reorderRule, AlertService $alertService): RedirectResponse
    {
        $productId = $reorderRule->product_id;
        $warehouseId = $reorderRule->warehouse_id;

        $reorderRule->delete();

        $alertService->resolveActiveAlertForPair($productId, $warehouseId);

        return redirect()
            ->route('reorder-rules.index')
            ->with('status', 'Reorder rule removed.');
    }
}
