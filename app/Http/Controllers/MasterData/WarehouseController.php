<?php

namespace App\Http\Controllers\MasterData;

use App\Http\Controllers\Controller;
use App\Models\Inventory\StockBalance;
use App\Models\Inventory\StockLedger;
use App\Models\MasterData\Product;
use App\Models\MasterData\Warehouse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class WarehouseController extends Controller
{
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

        return view('warehouses.show', compact(
            'warehouse',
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

            $balance = StockBalance::where('warehouse_id', $lockedWarehouse->id)
                ->where('product_id', $product->id)
                ->lockForUpdate()
                ->first();

            if (!$balance) {
                $balance = StockBalance::create([
                    'warehouse_id' => $lockedWarehouse->id,
                    'product_id' => $product->id,
                    'on_hand' => 0,
                    'reserved' => 0,
                    'allocated' => 0,
                ]);
            }

            $quantity = (float) $validated['quantity'];
            $unitCost = (float) ($validated['unit_cost'] ?? $product->unit_cost);

            $balance->on_hand = (float) $balance->on_hand + $quantity;
            $balance->save();

            StockLedger::create([
                'product_id' => $product->id,
                'warehouse_id' => $lockedWarehouse->id,
                'transaction_type' => StockLedger::TYPE_INBOUND,
                'quantity' => $quantity,
                'unit_cost' => $unitCost,
                'reference_type' => 'opening_stock',
                'reference_id' => null,
                'user_id' => $request->user()->id,
                'recorded_at' => now(),
            ]);
        });

        return redirect()
            ->route('warehouses.show', $warehouse)
            ->with('success', 'Opening stock added and recorded in the stock ledger.');
    }
}
