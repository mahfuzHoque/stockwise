<?php

namespace App\Http\Controllers;

use App\Models\StockLedger;
use App\Models\Warehouse;
use App\Services\StockLedgerService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

class WarehouseController extends Controller
{
    public function index()
    {
        $products = DB::table('products')->get();
        $warehouses = Warehouse::all()->map(function ($wh) use ($products) {
            $wh->product_balances = $products->map(function ($product) use ($wh) {
                return [
                    'product_name' => $product->name,
                    'sku' => $product->sku ?? 'N/A',
                    'stock' => StockLedgerService::getStockOnHand($product->id, $wh->id),
                ];
            });
            $wh->total_stock = $wh->product_balances->sum('stock');
            return $wh;
        });

        return view('warehouses.index', compact('warehouses'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'code' => 'required|string|max:50|unique:warehouses,code',
            'status' => 'required|in:Active,Inactive',
        ]);

        Warehouse::create($validated);

        return redirect()->route('warehouses.index')->with('success', 'Warehouse created successfully.');
    }

    public function ledger()
    {
        $warehouses = Warehouse::where('status', 'Active')->get();
        $products = DB::table('products')->get();
        $entries = StockLedger::orderByDesc('id')->get();

        return view('ledger.index', compact('warehouses', 'products', 'entries'));
    }

    public function postLedger(Request $request)
    {
        $validated = $request->validate([
            'product_id' => 'required|integer|exists:products,id',
            'warehouse_id' => 'required|integer|exists:warehouses,id',
            'type' => 'required|in:Receipt,Issue,Adjustment',
            'quantity' => 'required|numeric|not_in:0',
            'reference_document' => 'nullable|string|max:255',
            'notes' => 'nullable|string|max:500',
        ]);

        // Ensure Issue entries are stored as negative quantities if user entered a positive number
        if ($validated['type'] === 'Issue' && $validated['quantity'] > 0) {
            $validated['quantity'] = -1 * abs($validated['quantity']);
        }

        StockLedgerService::postEntry($validated);

        return redirect()->route('ledger.index')->with('success', 'Immutable ledger entry recorded.');
    }

    public function attemptUpdate($id)
    {
        try {
            $entry = StockLedger::findOrFail($id);
            $entry->quantity = 9999;
            $entry->save();

            return redirect()->route('ledger.index')->with('error', 'Warning: Entry was modified.');
        } catch (Throwable $e) {
            return redirect()->route('ledger.index')->with('immutability_blocked', 'Immutability Enforced: ' . $e->getMessage());
        }
    }
}