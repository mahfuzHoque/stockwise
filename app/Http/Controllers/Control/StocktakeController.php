<?php

namespace App\Http\Controllers\Control;

use App\Http\Controllers\Controller;
use App\Models\Control\Stocktake;
use App\Models\MasterData\Warehouse;
use App\Services\StocktakeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Feature 17: physical stocktaking. */
class StocktakeController extends Controller
{
    public function __construct(private readonly StocktakeService $stocktakes) {}

    /** The list of count sessions, newest first. */
    public function index(): View
    {
        return view('stocktakes.index', [
            'stocktakes' => Stocktake::with(['warehouse', 'location', 'starter'])
                ->withCount('lines')
                ->latest('id')
                ->paginate(20),
        ]);
    }

    /** The form to start a count. */
    public function create(): View
    {
        return view('stocktakes.create', [
            'warehouses' => Warehouse::where('is_active', true)->with('locations')->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'warehouse_id' => [
                'required', 'integer',
                Rule::exists('warehouses', 'id')->where('is_active', true),
            ],
            'location_id' => [
                'nullable', 'integer',
                Rule::exists('locations', 'id')->where('warehouse_id', $request->input('warehouse_id')),
            ],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], [
            'location_id.exists' => 'Choose a location inside the selected warehouse.',
        ]);

        $stocktake = $this->stocktakes->start(
            (int) $data['warehouse_id'],
            isset($data['location_id']) ? (int) $data['location_id'] : null,
            $request->user()->id,
            $data['notes'] ?? null,
        );

        return redirect()
            ->route('stocktakes.show', $stocktake)
            ->with('status', 'Count started. Enter what you find on the shelf.');
    }

    /** The count sheet while open, and the results once completed. */
    public function show(Stocktake $stocktake): View
    {
        $stocktake->load(['warehouse', 'location', 'starter', 'completer', 'lines.product', 'lines.batch']);

        return view('stocktakes.show', [
            'stocktake' => $stocktake,
            'lines' => $stocktake->lines->sortBy([
                fn ($a, $b) => $a->product->sku <=> $b->product->sku,
                fn ($a, $b) => $a->id <=> $b->id,
            ]),
        ]);
    }

    /** Save the counts and, if that button was used, complete the session. */
    public function update(Request $request, Stocktake $stocktake): RedirectResponse
    {
        $data = $request->validate([
            'counts' => ['required', 'array'],
            'counts.*' => ['nullable', 'integer', 'min:0', 'max:99999999'],
        ], [
            'counts.*.integer' => 'Counts must be whole numbers.',
            'counts.*.min' => 'A count cannot be below 0.',
        ]);

        $this->stocktakes->saveCounts($stocktake, $data['counts']);

        if ($request->input('action') !== 'complete') {
            return redirect()
                ->route('stocktakes.show', $stocktake)
                ->with('status', 'Counts saved.');
        }

        $this->stocktakes->complete($stocktake, $request->user()->id);

        return redirect()
            ->route('stocktakes.show', $stocktake)
            ->with('status', 'Count completed. Stock has not been changed.');
    }
}