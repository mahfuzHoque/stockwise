<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">
                Product Management
            </h2>

            @if (auth()->user()->canManageProducts())
                <a href="{{ route('products.create') }}"
                   class="px-4 py-2 bg-indigo-600 text-white rounded-md hover:bg-indigo-700">
                    + Add Product
                </a>
            @endif
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">

            @if (session('success'))
                <div class="mb-4 p-4 bg-green-100 text-green-800 rounded-md">
                    {{ session('success') }}
                </div>
            @endif
@if (session('error'))
    <div class="mb-4 p-4 bg-red-100 text-red-800 rounded-md">
        {{ session('error') }}
    </div>
@endif

            @if ($errors->any())
                <div class="mb-4 p-4 bg-red-100 text-red-800 rounded-md">
                    <ul class="list-disc list-inside">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="bg-white p-6 shadow-sm sm:rounded-lg mb-6">
                <form method="GET" action="{{ route('products.index') }}"
                      class="grid grid-cols-1 md:grid-cols-4 gap-4">

                    <input type="text"
                           name="search"
                           value="{{ request('search') }}"
                           placeholder="Search SKU or product name"
                           class="rounded-md border-gray-300">

                    <select name="category" class="rounded-md border-gray-300">
                        <option value="">All Categories</option>
                        @foreach ($categories as $category)
                            <option value="{{ $category }}"
                                @selected(request('category') === $category)>
                                {{ $category }}
                            </option>
                        @endforeach
                    </select>

                    <select name="status" class="rounded-md border-gray-300">
                        <option value="">All Statuses</option>
                        @foreach (['active', 'inactive', 'discontinued'] as $status)
                            <option value="{{ $status }}"
                                @selected(request('status') === $status)>
                                {{ ucfirst($status) }}
                            </option>
                        @endforeach
                    </select>

                    <div class="flex gap-2">
                        <button type="submit"
                                class="px-4 py-2 bg-gray-800 text-white rounded-md hover:bg-gray-700">
                            Filter
                        </button>

                        <a href="{{ route('products.index') }}"
                           class="px-4 py-2 bg-gray-200 text-gray-800 rounded-md hover:bg-gray-300">
                            Reset
                        </a>
                    </div>
                </form>
            </div>

            <div class="bg-white shadow-sm sm:rounded-lg overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">SKU</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Product</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Category</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Unit</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Unit Cost</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Minimum Stock</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Status</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Actions</th>
                            </tr>
                        </thead>

                        <tbody class="bg-white divide-y divide-gray-200">
                            @forelse ($products as $product)
                                <tr>
                                    <td class="px-6 py-4 text-sm font-medium text-gray-900">
                                        {{ $product->sku }}
                                    </td>

                                    <td class="px-6 py-4 text-sm text-gray-700">
                                        {{ $product->name }}
                                    </td>

                                    <td class="px-6 py-4 text-sm text-gray-700">
                                        {{ $product->category }}
                                    </td>

                                    <td class="px-6 py-4 text-sm text-gray-700">
                                        {{ $product->unit_of_measure }}
                                    </td>

                                    <td class="px-6 py-4 text-sm text-gray-700">
                                        {{ number_format((float) $product->unit_cost, 2) }}
                                    </td>

                                    <td class="px-6 py-4 text-sm text-gray-700">
                                        {{ $product->minimum_stock_level }}
                                    </td>

                                    <td class="px-6 py-4 text-sm">
                                        <span class="px-2 py-1 rounded-full text-xs
                                            {{ $product->status === 'active' ? 'bg-green-100 text-green-800' : ($product->status === 'inactive' ? 'bg-gray-100 text-gray-800' : 'bg-red-100 text-red-800') }}">
                                            {{ ucfirst($product->status) }}
                                        </span>
                                    </td>

                                    <td class="px-6 py-4 text-sm whitespace-nowrap">
                                        @if (auth()->user()->canManageProducts())
                                        <a href="{{ route('products.edit', $product) }}"
                                           class="text-indigo-600 hover:text-indigo-900 mr-3">
                                            Edit
                                        </a>

                                        @if ($product->status === 'active')
    <form method="POST"
          action="{{ route('products.deactivate', $product) }}"
          class="inline"
          onsubmit="return confirm('Are you sure you want to deactivate this product?')">
        @csrf
        @method('PATCH')

        <button type="submit"
                class="text-red-600 hover:text-red-900">
            Deactivate
        </button>
    </form>

@elseif ($product->status === 'inactive')
    <form method="POST"
          action="{{ route('products.activate', $product) }}"
          class="inline"
          onsubmit="return confirm('Are you sure you want to activate this product?')">
        @csrf
        @method('PATCH')

        <button type="submit"
                class="text-green-600 hover:text-green-900">
            Activate
        </button>
    </form>
@endif

@else
    <span class="text-gray-500">Read Only</span>
@endif
</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="8" class="px-6 py-8 text-center text-gray-500">
                                        No products found.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <div class="p-4">
                    {{ $products->links() }}
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
