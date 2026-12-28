<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\MasterData\Product;
use App\Models\MasterData\Warehouse;
use App\Services\AllocationService;
use App\Services\StockAvailabilityCheckResult;
use App\Services\StockAvailabilityService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Feature 16: issue stock from batches chosen by FIFO or FEFO. */
class AllocationController extends Controller
{
    public function __construct(
        private readonly AllocationService $allocations,
        private readonly StockAvailabilityService $availability,
    ) {}

    /** The form: product, warehouse and quantity. */
    public function create(): View
    {
        return view('allocations.create', [
            'products' => Product::orderBy('name')->get(['id', 'sku', 'name', 'allocation_method']),
            'warehouses' => Warehouse::where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    /** Show the proposed batches. Nothing is saved here. */
    public function preview(Request $request): View
    {
        return $this->orBackToForm(function () use ($request) {
            $data = $request->validate($this->rules());
            $product = Product::findOrFail($data['product_id']);

            $picks = $this->allocations->propose(
                $product,
                (int) $data['warehouse_id'],
                (int) $data['quantity'],
            );

            // Recording a batch does not add stock, so check that too.
            $this->availability->ensureRequestIsAllowed(
                productId: $product->id,
                warehouseId: (int) $data['warehouse_id'],
                requestType: StockAvailabilityCheckResult::REQUEST_TYPE_ISSUE,
                requestedQuantity: (int) $data['quantity'],
                lockForUpdate: false,
            );

            return view('allocations.preview', [
                'product' => $product,
                'warehouse' => Warehouse::findOrFail($data['warehouse_id']),
                'quantity' => (int) $data['quantity'],
                'notes' => $data['notes'] ?? null,
                'picks' => $picks,
                'code' => $this->allocations->fingerprint($picks),
            ]);
        });
    }

    /** The user confirmed the preview, so issue the stock. */
    public function store(Request $request): RedirectResponse
    {
        return $this->orBackToForm(function () use ($request) {
            $data = $request->validate($this->rules() + [
                'code' => ['required', 'string'],
            ]);
            $product = Product::findOrFail($data['product_id']);

            $this->allocations->issue(
                $product,
                (int) $data['warehouse_id'],
                (int) $data['quantity'],
                $request->user()->id,
                $data['code'],
                $data['notes'] ?? null,
            );

            return redirect()
                ->route('batches.index', ['product_id' => $product->id])
                ->with('status', "Issued {$data['quantity']} of {$product->sku}.");
        });
    }

    private function rules(): array
    {
        return [
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'warehouse_id' => [
                'required', 'integer',
                Rule::exists('warehouses', 'id')->where('is_active', true),
            ],
            'quantity' => ['required', 'integer', 'min:1', 'max:99999999'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /** Any error returns to the form, with a message and the typed values. */
    private function orBackToForm(callable $action): mixed
    {
        try {
            return $action();
        } catch (ValidationException $e) {
            throw $e->redirectTo(route('allocations.create'));
        }
    }
}