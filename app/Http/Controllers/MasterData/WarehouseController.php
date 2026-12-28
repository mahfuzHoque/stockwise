<?php

namespace App\Http\Controllers\MasterData;

use App\Http\Controllers\Controller;
use App\Models\Inventory\StockBalance;
use App\Models\Inventory\StockLedger;
use App\Models\MasterData\Product;
use App\Models\MasterData\Warehouse;
use App\Services\LedgerService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class WarehouseController extends Controller
{
    public function __construct(private readonly LedgerService $ledgerService) {}

    public function index(): View
    {
        $warehouses = Warehouse::withCount('stockBalances')
            ->orderBy('name')
            ->paginate(10);

        return view('warehouses.index', compact('warehouses'));
    }

    public function create(): View
    {
        return view('warehouses.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'code' => [
                'required',
                'string',
                'max:50',
                'regex:/^[A-Za-z0-9._-]+$/',
                'unique:warehouses,code',
            ],
            'name' => ['required', 'string', 'max:150'],
            'location' => ['nullable', 'string', 'max:2000'],
        ]);

        $validated['is_active'] = true;

        Warehouse::create($validated);

        return redirect()
            ->route('warehouses.index')
            ->with('success', 'Warehouse created successfully.');
    }

    public function show(Warehouse $warehouse): View
    {
        $balances = StockBalance::with('product')
            ->where('warehouse_id', $warehouse->id)
            ->orderBy('product_id')
            ->paginate(15);

        $products = Product::active()
            ->orderBy('name')
            ->get();

        $locationStock = StockLedger::with(['product:id,sku,name', 'location'])
            ->selectRaw('product_id, location_id, SUM(quantity) as units')
            ->where('warehouse_id', $warehouse->id)
            ->groupBy('product_id', 'location_id')
            ->havingRaw('SUM(quantity) <> 0')
            ->orderBy('product_id')->orderBy('location_id')
            ->get();

        return view('warehouses.show', compact(
            'warehouse',
            'locationStock',
            'balances',
            'products'
        ));
    }

    public function addOpeningStock(
        Request $request,
        Warehouse $warehouse
    ): RedirectResponse {
        $validated = $request->validate([
            'product_id' => [
                'required',
                'integer',
                'exists:products,id',
            ],
            'location_id' => [
                'nullable',
                'integer',
                Rule::exists('locations', 'id')->where('warehouse_id', $warehouse->id),
            ],
            'quantity' => [
                'required',
                'numeric',
                'gt:0',
                'max:99999999.9999',
            ],
            'unit_cost' => [
                'nullable',
                'numeric',
                'min:0',
                'max:99999999.9999',
            ],
        ]);

        DB::transaction(function () use (
            $validated,
            $warehouse,
            $request
        ) {
            $lockedWarehouse = Warehouse::whereKey($warehouse->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (!$lockedWarehouse->is_active) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'warehouse' => 'Cannot add stock to an inactive warehouse.',
                ]);
            }

            $product = Product::whereKey($validated['product_id'])
                ->lockForUpdate()
                ->firstOrFail();

            if (!$product->isActive()) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'product_id' => 'Stock can only be added for active products.',
                ]);
            }

            // LedgerService posts the ledger row AND creates/increments
            // StockBalance.on_hand for us - no manual balance write needed
            // here any more (see Feature 3 integration notes).
            //
            // NOTE: Feature 3's ledger schema has no unit_cost column, so
            // the optional unit cost entered on this form is no longer
            // persisted onto the ledger row (it previously was). If cost
            // tracking on stock movements matters, extend
            // LedgerService::post() to accept and store it.
            $this->ledgerService->post(
                productId: $product->id,
                warehouseId: $lockedWarehouse->id,
                locationId: isset($validated['location_id']) ? (int) $validated['location_id'] : null,
                type: StockLedger::TYPE_RECEIPT,
                quantity: (int) round((float) $validated['quantity']),
                referenceType: 'opening_stock',
                referenceId: null,
                userId: $request->user()->id,
            );
        });

        return redirect()
            ->route('warehouses.show', $warehouse)
            ->with('success', 'Opening stock added and recorded in the stock ledger.');
    }
}
