<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Http\Requests\StockAvailabilityCheckRequest;
use App\Models\MasterData\Product;
use App\Models\MasterData\Warehouse;
use App\Services\StockAvailabilityCheckResult;
use App\Services\StockAvailabilityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StockAvailabilityController extends Controller
{
    public function index(Request $request, StockAvailabilityService $availabilityService): View
    {
        $filters = [
            'product_id' => $request->query('product_id'),
            'warehouse_id' => $request->query('warehouse_id'),
            'availability' => $request->query('availability'),
            'search' => is_string($request->query('search')) ? trim($request->query('search')) : '',
        ];

        $lookupProductId = is_numeric($filters['product_id']) ? (int) $filters['product_id'] : null;
        $lookupWarehouseId = is_numeric($filters['warehouse_id']) ? (int) $filters['warehouse_id'] : null;

        return view('stock-availability.index', [
            'balances' => $availabilityService->paginateBalances($filters),
            'summary' => $availabilityService->summarizeBalances($filters),
            'lookup' => $availabilityService->buildDetailedLookup($lookupProductId, $lookupWarehouseId),
            'checkResult' => $request->session()->get('availability_check'),
            'filters' => $filters,
            'requestTypes' => StockAvailabilityCheckResult::REQUEST_TYPE_LABELS,
            'products' => Product::orderBy('name')->get(['id', 'sku', 'name']),
            'warehouses' => Warehouse::orderBy('name')->get(['id', 'code', 'name']),
        ]);
    }

    public function check(
        StockAvailabilityCheckRequest $request,
        StockAvailabilityService $availabilityService,
    ): RedirectResponse|JsonResponse {
        $validated = $request->validated();

        $result = $availabilityService->checkRequest(
            productId: (int) $validated['product_id'],
            warehouseId: (int) $validated['warehouse_id'],
            requestType: $validated['request_type'],
            requestedQuantity: $validated['quantity'],
        );

        $product = Product::find($result->productId, ['id', 'sku', 'name', 'unit_of_measure']);
        $warehouse = Warehouse::find($result->warehouseId, ['id', 'code', 'name']);

        $payload = array_merge($result->toArray(), [
            'product_label' => $product ? "{$product->sku} - {$product->name}" : "#{$result->productId}",
            'warehouse_label' => $warehouse ? "{$warehouse->code} - {$warehouse->name}" : "#{$result->warehouseId}",
            'unit_of_measure' => $product?->unit_of_measure ?? '',
        ]);

        if ($request->expectsJson()) {
            return response()->json($payload, $result->isAllowed ? 200 : 422);
        }

        $redirect = redirect()
            ->route('stock-availability.index', [
                'product_id' => $result->productId,
                'warehouse_id' => $result->warehouseId,
            ])
            ->with('availability_check', $payload)
            ->withInput($validated);

        if ($result->isRejected()) {
            return $redirect->withErrors(['quantity' => $result->message]);
        }

        return $redirect->with('status', $result->message);
    }
}
