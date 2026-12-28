<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Http\Requests\StockLedgerRequest;
use App\Models\Inventory\StockLedger;
use App\Models\MasterData\Product;
use App\Models\MasterData\Warehouse;
use App\Models\User;
use App\Services\LedgerService;
use App\Services\StockAvailabilityCheckResult;
use App\Services\StockAvailabilityService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * Feature 3 - Real-Time Inventory Ledger.
 *
 * No update()/destroy() methods exist here on purpose - corrections are
 * made only through reverse(), which posts a new row. This, together with
 * the updating()/deleting() guards on the StockLedger model itself, is what
 * the spec means by "block update and delete operations in both the model
 * and controller." Access is enforced by the `role:` route middleware
 * (view: admin, warehouse_staff, auditor, approver; manage/reverse: admin,
 * warehouse_staff only) and re-checked in StockLedgerRequest::authorize().
 */
class InventoryController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->only(['product_id', 'warehouse_id', 'type', 'user_id', 'date_from', 'date_to']);

        $entries = StockLedger::query()
            ->filter($filters)
            ->with(['product:id,sku,name', 'warehouse:id,name', 'user:id,name', 'location'])
            ->latest('created_at')
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        $stockOnHand = null;
        if (! empty($filters['product_id']) && ! empty($filters['warehouse_id'])) {
            $stockOnHand = StockLedger::stockOnHand((int) $filters['product_id'], (int) $filters['warehouse_id']);
        }

        $stockOnHandSummary = StockLedger::query()
            ->selectRaw('product_id, warehouse_id, SUM(quantity) as on_hand')
            ->groupBy('product_id', 'warehouse_id')
            ->with(['product:id,sku,name', 'warehouse:id,name'])
            ->orderBy('product_id')
            ->limit(50)
            ->get();

        return view('ledger.index', [
            'entries' => $entries,
            'filters' => $filters,
            'stockOnHand' => $stockOnHand,
            'stockOnHandSummary' => $stockOnHandSummary,
            'products' => Product::orderBy('name')->get(['id', 'sku', 'name']),
            'warehouses' => Warehouse::orderBy('name')->get(['id', 'name']),
            'types' => StockLedger::TYPES,
            'users' => User::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function show(StockLedger $ledger): View
    {
        $ledger->load(['product', 'warehouse', 'location', 'user', 'reversedEntry.product', 'reversedEntry.warehouse']);

        return view('ledger.show', [
            'ledger' => $ledger,
            'hasBeenReversed' => $ledger->hasBeenReversed(),
            'stockOnHand' => StockLedger::stockOnHand($ledger->product_id, $ledger->warehouse_id),
        ]);
    }

    public function create(): View
    {
        // Matches TransferController::create()'s convention: only active
        // products/warehouses are offered when posting a NEW movement.
        return view('ledger.create', [
            'products' => Product::active()->orderBy('name')->get(['id', 'sku', 'name']),
            'warehouses' => Warehouse::where('is_active', true)->with('locations')->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(
        StockLedgerRequest $request,
        LedgerService $ledgerService,
        StockAvailabilityService $availability,
    ): RedirectResponse
    {
        $validated = $request->validated();
        $magnitude = (int) $validated['quantity'];

        $signedQuantity = match ($validated['type']) {
            StockLedger::TYPE_ISSUE => -$magnitude,
            StockLedger::TYPE_ADJUSTMENT => ($validated['direction'] ?? 'increase') === 'decrease' ? -$magnitude : $magnitude,
        };

        $productId = (int) $validated['product_id'];
        $warehouseId = (int) $validated['warehouse_id'];
        $locationId = isset($validated['location_id']) ? (int) $validated['location_id'] : null;

        $ledger = DB::transaction(function () use (
            $validated, $request, $ledgerService, $availability, $signedQuantity, $magnitude, $productId, $warehouseId, $locationId,
        ) {
            if ($signedQuantity < 0) {
                // Locks the balance, so two people cannot take the same units.
                $availability->ensureRequestIsAllowed($productId, $warehouseId, StockAvailabilityCheckResult::REQUEST_TYPE_ISSUE, $magnitude);
                $inPlace = StockLedger::stockAtLocation($productId, $warehouseId, $locationId);
                if ($magnitude > $inPlace) {
                    throw ValidationException::withMessages([
                        'location_id' => $locationId === null
                            ? "Only {$inPlace} units are unassigned. Choose the location that holds the stock."
                            : "This location holds only {$inPlace} units.",
                    ]);
                }
            }

            return $ledgerService->post(
                productId: $productId,
                warehouseId: $warehouseId,
                type: $validated['type'],
                quantity: $signedQuantity,
                referenceType: 'manual_entry',
                referenceId: null,
                userId: $request->user()->id,
                locationId: $locationId,
                notes: $validated['notes'] ?? null,
            );
        });

        return redirect()
            ->route('ledger.show', $ledger)
            ->with('success', 'Ledger entry posted successfully.');
    }

    public function reverse(Request $request, StockLedger $ledger, LedgerService $ledgerService): RedirectResponse
    {
        abort_unless($request->user()->canManageLedger(), 403);

        $request->validate([
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        try {
            $reversal = $ledgerService->reverse($ledger->id, $request->user()->id, $request->input('notes'));
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['reverse' => $e->getMessage()]);
        }

        return redirect()
            ->route('ledger.show', $reversal)
            ->with('success', "Reversal posted for ledger entry #{$ledger->id}.");
    }
}
