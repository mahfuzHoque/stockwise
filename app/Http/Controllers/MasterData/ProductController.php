<?php

namespace App\Http\Controllers\MasterData;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreProductRequest;
use App\Http\Requests\UpdateProductRequest;
use App\Models\MasterData\Product;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Illuminate\Support\Facades\DB;

class ProductController extends Controller
{
    public function index(Request $request): View
    {
        $products = Product::query()
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = $request->input('search');

                $query->where(function ($query) use ($search) {
                    $query->where('sku', 'like', "%{$search}%")
                        ->orWhere('name', 'like', "%{$search}%");
                });
            })
            ->when($request->filled('category'), function ($query) use ($request) {
                $query->where('category', $request->input('category'));
            })
            ->when($request->filled('status'), function ($query) use ($request) {
                $query->where('status', $request->input('status'));
            })
            ->latest()
            ->paginate(10)
            ->withQueryString();

        $categories = Product::query()
            ->select('category')
            ->distinct()
            ->orderBy('category')
            ->pluck('category');

        return view('products.index', compact('products', 'categories'));
    }

    public function create(): View
    {
        return view('products.create');
    }

    public function store(StoreProductRequest $request): RedirectResponse
    {
        Product::create($request->validated());

        return redirect()
            ->route('products.index')
            ->with('success', 'Product created successfully.');
    }

    public function edit(Product $product): View
    {
        return view('products.edit', compact('product'));
    }

    public function update(
        UpdateProductRequest $request,
        Product $product
    ): RedirectResponse {
        $product->update($request->validated());

        return redirect()
            ->route('products.index')
            ->with('success', 'Product updated successfully.');
    }

       public function deactivate(Product $product): RedirectResponse
    {
        $hasStock = DB::table('stock_balances')
            ->where('product_id', $product->id)
            ->where(function ($query) {
                $query->where('on_hand', '>', 0)
                    ->orWhere('reserved', '>', 0)
                    ->orWhere('allocated', '>', 0);
            })
            ->exists();

        if ($hasStock) {
            return redirect()
                ->route('products.index')
                ->with(
                    'error',
                    'This product cannot be deactivated because inventory exists.'
                );
        }

        $product->deactivate();

        return redirect()
            ->route('products.index')
            ->with('success', 'Product deactivated successfully.');
    }

    public function activate(Product $product): RedirectResponse
    {
        if ($product->status !== Product::STATUS_INACTIVE) {
            return redirect()
                ->route('products.index')
                ->with('error', 'Only inactive products can be activated.');
        }

        $product->status = Product::STATUS_ACTIVE;
        $product->save();

        return redirect()
            ->route('products.index')
            ->with('success', 'Product activated successfully.');
    }
}
