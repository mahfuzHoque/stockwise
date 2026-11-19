<?php

namespace App\Http\Controllers\MasterData;

use App\Http\Controllers\Controller;
use App\Http\Requests\SupplierProductRequest;
use App\Http\Requests\SupplierRequest;
use App\Models\MasterData\Product;
use App\Models\MasterData\Supplier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Feature 7 - Supplier Management.
 *
 * Role checks are enforced by the "role:" route middleware (see routes/procurement.php)
 * and again in the Form Requests' authorize(). No SQL or business rules live here.
 */
class SupplierController extends Controller
{
    public function index(Request $request): View
    {
        $search = $request->query('search');

        return view('suppliers.index', [
            'suppliers' => Supplier::listing(is_string($search) ? $search : null),
            'search' => is_string($search) ? $search : '',
        ]);
    }

    public function create(): View
    {
        return view('suppliers.create', ['supplier' => new Supplier]);
    }

    public function store(SupplierRequest $request): RedirectResponse
    {
        $supplier = Supplier::create($request->validated());

        return redirect()->route('suppliers.show', $supplier)
            ->with('status', 'Supplier created.');
    }

    public function show(Supplier $supplier): View
    {
        return view('suppliers.show', [
            'supplier' => $supplier,
            'products' => $supplier->products,
            'linkableProducts' => $supplier->linkableProducts(),
        ]);
    }

    public function edit(Supplier $supplier): View
    {
        return view('suppliers.edit', ['supplier' => $supplier]);
    }

    public function update(SupplierRequest $request, Supplier $supplier): RedirectResponse
    {
        $supplier->update($request->validated());

        return redirect()->route('suppliers.show', $supplier)
            ->with('status', 'Supplier updated.');
    }

    // ---- status (no hard delete) -------------------------------------

    public function activate(Supplier $supplier): RedirectResponse
    {
        $supplier->activate();

        return back()->with('status', "{$supplier->name} is now active.");
    }

    public function deactivate(Supplier $supplier): RedirectResponse
    {
        $supplier->deactivate();

        return back()->with('status', "{$supplier->name} has been deactivated.");
    }

    // ---- product linking ---------------------------------------------

    public function linkProduct(SupplierProductRequest $request, Supplier $supplier): RedirectResponse
    {
        $supplier->linkProduct(
            (int) $request->validated('product_id'),
            $request->validated('agreed_price'),
        );

        return back()->with('status', 'Product linked.');
    }

    public function updateProductPrice(SupplierProductRequest $request, Supplier $supplier, Product $product): RedirectResponse
    {
        $supplier->updateAgreedPrice($product, $request->validated('agreed_price'));

        return back()->with('status', 'Agreed price updated.');
    }

    public function unlinkProduct(Supplier $supplier, Product $product): RedirectResponse
    {
        $supplier->unlinkProduct($product);

        return back()->with('status', 'Product unlinked.');
    }
}
