<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\Inventory\ReorderRule;
use App\Services\ReorderPlanningService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ReorderController extends Controller
{
    public function index(ReorderPlanningService $planning): View
    {
        return view('reorder-planning.index', [
            'suggestions' => $planning->suggestions(),
            'unplannedRules' => ReorderRule::whereNull('max_level')->count(),
        ]);
    }

    public function store(Request $request, ReorderRule $reorderRule, ReorderPlanningService $planning): RedirectResponse
    {
        $data = $request->validate(['supplier_id' => ['required', 'integer']]);
        $order = $planning->createDraft($reorderRule, (int) $data['supplier_id'], $request->user());

        return to_route('purchase-orders.show', $order)
            ->with('success', 'Draft created from the reorder suggestion. Review it, then submit it for approval.');
    }
}
