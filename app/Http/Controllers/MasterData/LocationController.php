<?php

namespace App\Http\Controllers\MasterData;

use App\Http\Controllers\Controller;
use App\Models\MasterData\Location;
use App\Models\MasterData\Warehouse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class LocationController extends Controller
{
    public function store(Request $request, Warehouse $warehouse): RedirectResponse
    {
        $data = $request->validate([
            'zone' => ['required', 'string', 'max:50'],
            'rack' => ['required', 'string', 'max:50'],
            'bin' => [
                'required', 'string', 'max:50',
                Rule::unique('locations')->where(fn ($query) => $query
                    ->where('warehouse_id', $warehouse->id)
                    ->where('zone', $request->input('zone'))
                    ->where('rack', $request->input('rack'))),
            ],
        ], ['bin.unique' => 'This location already exists in this warehouse.']);

        $location = $warehouse->locations()->create($data);

        return to_route('warehouses.show', $warehouse)->with('success', "Location {$location->label()} added.");
    }

    public function destroy(Location $location): RedirectResponse
    {
        // Ledger history must keep pointing at a real location.
        if ($location->stockLedgers()->exists()) {
            throw ValidationException::withMessages(['location' => 'A location with ledger history cannot be removed.']);
        }
        $location->delete();

        return to_route('warehouses.show', $location->warehouse_id)->with('success', "Location {$location->label()} removed.");
    }
}
