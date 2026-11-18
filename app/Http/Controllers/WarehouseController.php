<?php

namespace App\Http\Controllers;

use App\Models\Warehouse;
use App\Models\Location;
use Illuminate\Http\Request;

class WarehouseController extends Controller
{
    // Display list of warehouses
    public function index()
    {
        $warehouses = Warehouse::with('locations')->get();
        return view('warehouses.index', compact('warehouses'));
    }

    // Store a new warehouse
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|unique:warehouses,name|max:255',
            'code' => 'required|string|unique:warehouses,code|max:50',
            'status' => 'required|in:Active,Inactive,Discontinued',
        ]);

        Warehouse::create($validated);

        return redirect()->back()->with('success', 'Warehouse created successfully.');
    }

    // Store a storage location inside a warehouse
    public function storeLocation(Request $request, Warehouse $warehouse)
    {
        $validated = $request->validate([
            'zone' => 'required|string|max:50',
            'rack' => 'required|string|max:50',
            'bin' => 'required|string|max:50',
        ]);

        // Ensure unique bin per warehouse
        $exists = $warehouse->locations()
            ->where('zone', $validated['zone'])
            ->where('rack', $validated['rack'])
            ->where('bin', $validated['bin'])
            ->exists();

        if ($exists) {
            return redirect()->back()->withErrors(['location' => 'This exact Zone/Rack/Bin location already exists in this warehouse.']);
        }

        $warehouse->locations()->create($validated);

        return redirect()->back()->with('success', 'Location added successfully.');
    }

    // Delete a warehouse safely
    public function destroy(Warehouse $warehouse)
    {
        try {
            $warehouse->delete();
            return redirect()->route('warehouses.index')->with('success', 'Warehouse deleted successfully.');
        } catch (\Exception $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }
}
