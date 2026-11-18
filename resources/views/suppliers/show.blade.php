<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">{{ $supplier->name }}</h2>
            <a href="{{ route('suppliers.index') }}" class="text-sm text-gray-600 hover:text-gray-900">&larr; All suppliers</a>
        </div>
    </x-slot>

    @php($canManage = auth()->user()->canManageSuppliers())

    <div class="py-8">
        <div class="max-w-5xl mx-auto sm:px-6 lg:px-8 space-y-6">
            <x-flash-status />

            {{-- Profile --}}
            <div class="bg-white shadow-sm sm:rounded-lg p-6">
                <div class="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <span class="inline-flex rounded-full px-2 py-0.5 text-xs font-semibold {{ $supplier->isActive() ? 'bg-green-100 text-green-800' : 'bg-gray-200 text-gray-700' }}">
                            {{ ucfirst($supplier->status) }}
                        </span>
                    </div>
                    @if ($canManage)
                        <div class="flex items-center gap-2">
                            <a href="{{ route('suppliers.edit', $supplier) }}"><x-secondary-button>Edit</x-secondary-button></a>
                            @if ($supplier->isActive())
                                <form method="POST" action="{{ route('suppliers.deactivate', $supplier) }}" onsubmit="return confirm('Deactivate this supplier? It will no longer be selectable on new purchase orders.')">
                                    @csrf @method('PATCH')
                                    <x-danger-button>Deactivate</x-danger-button>
                                </form>
                            @else
                                <form method="POST" action="{{ route('suppliers.activate', $supplier) }}">
                                    @csrf @method('PATCH')
                                    <x-primary-button>Activate</x-primary-button>
                                </form>
                            @endif
                        </div>
                    @endif
                </div>

                <dl class="mt-4 grid grid-cols-1 gap-x-6 gap-y-4 text-sm sm:grid-cols-2">
                    <div><dt class="text-gray-500">Contact person</dt><dd class="font-medium text-gray-900">{{ $supplier->contact_person }}</dd></div>
                    <div><dt class="text-gray-500">Email</dt><dd class="font-medium text-gray-900">{{ $supplier->email }}</dd></div>
                    <div><dt class="text-gray-500">Phone</dt><dd class="font-medium text-gray-900">{{ $supplier->phone }}</dd></div>
                    <div><dt class="text-gray-500">Lead time</dt><dd class="font-medium text-gray-900">{{ $supplier->lead_time_days }} days</dd></div>
                    <div><dt class="text-gray-500">Payment terms</dt><dd class="font-medium text-gray-900">{{ $supplier->payment_terms ?: '-' }}</dd></div>
                    <div><dt class="text-gray-500">Address</dt><dd class="font-medium text-gray-900 whitespace-pre-line">{{ $supplier->address ?: '-' }}</dd></div>
                </dl>
            </div>

            {{-- Supplied products --}}
            <div class="bg-white shadow-sm sm:rounded-lg p-6">
                <h3 class="text-lg font-medium text-gray-900">Supplied products</h3>

                <div class="mt-4 overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                            <tr>
                                <th class="py-2 pe-4">SKU</th>
                                <th class="py-2 pe-4">Product</th>
                                <th class="py-2 pe-4">Agreed price</th>
                                @if ($canManage)<th class="py-2"></th>@endif
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @forelse ($products as $product)
                                <tr>
                                    <td class="py-2 pe-4">{{ $product->sku }}</td>
                                    <td class="py-2 pe-4 font-medium text-gray-900">{{ $product->name }}</td>
                                    <td class="py-2 pe-4">
                                        @if ($canManage)
                                            <form method="POST" action="{{ route('suppliers.products.update', [$supplier, $product]) }}" class="flex items-center gap-2">
                                                @csrf @method('PATCH')
                                                <x-text-input name="agreed_price" type="number" step="0.0001" min="0.0001" class="w-32 py-1 text-sm" :value="rtrim(rtrim($product->pivot->agreed_price, '0'), '.')" required />
                                                <x-secondary-button type="submit">Update</x-secondary-button>
                                            </form>
                                        @else
                                            {{ number_format((float) $product->pivot->agreed_price, 2) }}
                                        @endif
                                    </td>
                                    @if ($canManage)
                                        <td class="py-2 text-right">
                                            <form method="POST" action="{{ route('suppliers.products.destroy', [$supplier, $product]) }}" onsubmit="return confirm('Unlink this product from the supplier?')">
                                                @csrf @method('DELETE')
                                                <button type="submit" class="text-red-600 hover:text-red-800">Unlink</button>
                                            </form>
                                        </td>
                                    @endif
                                </tr>
                            @empty
                                <tr><td colspan="4" class="py-6 text-center text-gray-500">No products linked yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @error('product_id')<x-input-error :messages="[$message]" class="mt-3" />@enderror
                @error('agreed_price')<x-input-error :messages="[$message]" class="mt-3" />@enderror

                @if ($canManage)
                    <form method="POST" action="{{ route('suppliers.products.store', $supplier) }}" class="mt-6 flex flex-wrap items-end gap-4 border-t pt-6">
                        @csrf
                        <div>
                            <x-input-label for="product_id" value="Link a product" />
                            <select id="product_id" name="product_id" required class="mt-1 block w-64 border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm">
                                <option value="">Choose a product...</option>
                                @foreach ($linkableProducts as $option)
                                    <option value="{{ $option->id }}" @selected((string) old('product_id') === (string) $option->id)>{{ $option->sku }} - {{ $option->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <x-input-label for="agreed_price" value="Agreed price" />
                            <x-text-input id="agreed_price" name="agreed_price" type="number" step="0.0001" min="0.0001" class="mt-1 block w-36" :value="old('agreed_price')" required />
                        </div>
                        <x-primary-button>Link product</x-primary-button>
                    </form>
                @endif
            </div>
        </div>
    </div>
</x-app-layout>
