
<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">
                {{ $warehouse->name }}
            </h2>

            <a href="{{ route('warehouses.index') }}"
               class="px-4 py-2 bg-gray-200 text-gray-800 rounded-md">
                Back to Warehouses
            </a>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">

            @if (session('success'))
                <div class="mb-4 p-4 bg-green-100 text-green-800 rounded-md">
                    {{ session('success') }}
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
                <h3 class="text-lg font-semibold mb-4">
                    Warehouse Information
                </h3>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-4 text-sm">
                    <div>
                        <span class="text-gray-500">Code</span>
                        <p class="font-medium">{{ $warehouse->code }}</p>
                    </div>

                    <div>
                        <span class="text-gray-500">Location</span>
                        <p class="font-medium">{{ $warehouse->location ?? 'Not specified' }}</p>
                    </div>

                    <div>
                        <span class="text-gray-500">Status</span>
                        <p class="font-medium">
                            {{ $warehouse->is_active ? 'Active' : 'Inactive' }}
                        </p>
                    </div>
                </div>
            </div>

            @if ($warehouse->is_active && auth()->user()->canManageLedger())
                <div class="bg-white p-6 shadow-sm sm:rounded-lg mb-6">
                    <h3 class="text-lg font-semibold mb-4">
                        Add Opening Stock
                    </h3>

                    <p class="text-sm text-gray-500 mb-4">
                        Add initial inventory quantities. Each addition creates a receipt in the inventory ledger.
                    </p>

                    <form method="POST"
                          action="{{ route('warehouses.opening-stock', $warehouse) }}"
                          class="grid grid-cols-1 md:grid-cols-5 gap-4">
                        @csrf

                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">
                                Product
                            </label>

                            <select name="product_id"
                                    required
                                    class="w-full rounded-md border-gray-300">
                                <option value="">Select Product</option>

                                @foreach ($products as $product)
                                    <option value="{{ $product->id }}"
                                        @selected(old('product_id') == $product->id)>
                                        {{ $product->sku }} - {{ $product->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">
                                Quantity
                            </label>

                            <input type="number"
                                   name="quantity"
                                   min="0.0001"
                                   step="0.0001"
                                   required
                                   value="{{ old('quantity') }}"
                                   class="w-full rounded-md border-gray-300">
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">
                                Unit Cost (optional)
                            </label>

                            <input type="number"
                                   name="unit_cost"
                                   min="0"
                                   step="0.0001"
                                   value="{{ old('unit_cost') }}"
                                   class="w-full rounded-md border-gray-300">
                        </div>

                        <div>
                            <label for="location_id" class="block text-sm font-medium text-gray-700 mb-1">
                                Storage location (optional)
                            </label>
                            <select id="location_id" name="location_id" class="w-full rounded-md border-gray-300">
                                <option value="">Unassigned</option>
                                @foreach ($warehouse->locations as $location)
                                    <option value="{{ $location->id }}" @selected(old('location_id') == $location->id)>{{ $location->label() }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="flex items-end">
                            <button type="submit"
                                    class="w-full px-4 py-2 bg-indigo-600 text-white rounded-md hover:bg-indigo-700">
                                Add Stock
                            </button>
                        </div>
                    </form>
                </div>
            @endif

            <div class="bg-white p-6 shadow-sm sm:rounded-lg mb-6 text-sm">
                <h3 class="text-lg font-semibold mb-4">Storage Locations</h3>
                <ul class="divide-y">
                    @forelse ($warehouse->locations as $location)
                        <li class="flex items-center justify-between py-2">
                            <span>{{ $location->label() }}</span>
                            @if (auth()->user()->canManageLedger())
                                <form method="POST" action="{{ route('locations.destroy', $location) }}">
                                    @csrf @method('DELETE')
                                    <button class="text-red-600 hover:text-red-800" aria-label="Remove {{ $location->label() }}">Remove</button>
                                </form>
                            @endif
                        </li>
                    @empty
                        <li class="py-2 text-gray-500">No locations yet.</li>
                    @endforelse
                </ul>
                @if (auth()->user()->canManageLedger())
                    <form method="POST" action="{{ route('locations.store', $warehouse) }}" class="mt-4 flex flex-wrap items-end gap-3">
                        @csrf
                        @foreach (['zone' => 'Zone', 'rack' => 'Rack', 'bin' => 'Bin'] as $field => $label)
                            <div>
                                <x-input-label :for="$field" :value="$label" />
                                <x-text-input :id="$field" :name="$field" maxlength="50" class="mt-1 w-32 text-sm" :value="old($field)" required />
                            </div>
                        @endforeach
                        <x-primary-button>Add location</x-primary-button>
                    </form>
                @endif
                <h4 class="mt-6 font-semibold">Stock by location</h4>
                <ul class="divide-y">
                    @forelse ($locationStock as $row)
                        <li class="flex justify-between py-2">
                            <span>{{ $row->product->name }} ({{ $row->product->sku }}) · {{ $row->location?->label() ?? 'Unassigned' }}</span>
                            <strong>{{ (int) $row->units }}</strong>
                        </li>
                    @empty
                        <li class="py-2 text-gray-500">No stock yet.</li>
                    @endforelse
                </ul>
            </div>

            <div class="bg-white shadow-sm sm:rounded-lg overflow-hidden">
                <div class="p-6">
                    <h3 class="text-lg font-semibold">
                        Current Stock
                    </h3>
                </div>

                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">SKU</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Product</th>
                                <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase">On Hand</th>
                                <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase">Reserved</th>
                                <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase">Allocated</th>
                                <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase">Available</th>
                            </tr>
                        </thead>

                        <tbody class="divide-y divide-gray-200">
                            @forelse ($balances as $balance)
                                <tr>
                                    <td class="px-6 py-4 text-sm">{{ $balance->product->sku }}</td>
                                    <td class="px-6 py-4 text-sm">{{ $balance->product->name }}</td>
                                    <td class="px-6 py-4 text-sm text-right">{{ number_format((float) $balance->on_hand, 4) }}</td>
                                    <td class="px-6 py-4 text-sm text-right">{{ number_format((float) $balance->reserved, 4) }}</td>
                                    <td class="px-6 py-4 text-sm text-right">{{ number_format((float) $balance->allocated, 4) }}</td>
                                    <td class="px-6 py-4 text-sm text-right font-semibold">
                                        {{ number_format($balance->availableQuantity(), 4) }}
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="px-6 py-8 text-center text-gray-500">
                                        No stock has been added to this warehouse yet.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <div class="p-4">
                    {{ $balances->links() }}
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
