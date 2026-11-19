<?php

namespace App\Http\Controllers\Procurement;

use App\Http\Controllers\Controller;
use App\Http\Requests\BudgetRequest;
use App\Models\Procurement\Budget;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Feature 22 - Procurement Budget Control (budgets part).
 *
 * Role checks: "role:" route middleware (routes/procurement.php) + BudgetRequest::authorize().
 * No SQL or money formulas here; they live in the Budget model.
 */
class BudgetController extends Controller
{
    public function index(Request $request): View
    {
        $status = $request->query('status');

        return view('budgets.index', [
            'budgets' => Budget::listing(is_string($status) ? $status : null),
            'status' => is_string($status) ? $status : '',
        ]);
    }

    public function overview(): View
    {
        return view('budgets.overview', Budget::overview());
    }

    public function create(): View
    {
        return view('budgets.create', ['budget' => new Budget]);
    }

    public function store(BudgetRequest $request): RedirectResponse
    {
        Budget::create($request->validated());

        return redirect()->route('budgets.index')->with('status', 'Budget created.');
    }

    public function edit(Budget $budget): View
    {
        return view('budgets.edit', ['budget' => $budget]);
    }

    public function update(BudgetRequest $request, Budget $budget): RedirectResponse
    {
        $budget->update($request->validated());

        return redirect()->route('budgets.index')->with('status', 'Budget updated.');
    }

    public function activate(Budget $budget): RedirectResponse
    {
        $budget->activate();

        return back()->with('status', "{$budget->name} activated.");
    }

    public function deactivate(Budget $budget): RedirectResponse
    {
        $budget->deactivate();

        return back()->with('status', "{$budget->name} deactivated.");
    }
}
