
<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            Create Warehouse Transfer
        </h2>
    </x-slot>

    <div class="py-8">
        <div class="max-w-5xl mx-auto sm:px-6 lg:px-8">

            @if ($errors->any())
                <div class="mb-4 p-4 bg-red-100 text-red-800 rounded-md">
                    <ul class="list-disc list-inside">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <form method="POST" action="{{ route('transfers.store') }}">
                @csrf

                <div class="bg-white p-6 shadow-sm sm:rounded-lg mb-6">
                    <h3 class="text-lg font-semibold mb-5">
                        Transfer Information
                    </h3>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">
                                Source Warehouse
                            </label>

                            <select name="source_warehouse_id"
                                    required
                                    class="w-full rounded-md border-gray-300">
                                <option value="">Select Source</option>

                                @foreach ($warehouses as $warehouse)
                                    <option value="{{ $warehouse->id }}"
                                        @selected(old('source_warehouse_id') == $warehouse->id)>
                                        {{ $warehouse->code }} - {{ $warehouse->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">
                                Destination Warehouse
                            </label>

                            <select name="destination_warehouse_id"
                                    required
                                    class="w-full rounded-md border-gray-300">
                                <option value="">Select Destination</option>

                                @foreach ($warehouses as $warehouse)
                                    <option value="{{ $warehouse->id }}"
                                        @selected(old('destination_warehouse_id') == $warehouse->id)>
                                        {{ $warehouse->code }} - {{ $warehouse->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="md:col-span-2">
                            <label class="block text-sm font-medium text-gray-700 mb-1">
                                Notes (optional)
                            </label>

                            <textarea name="notes"
                                      rows="3"
                                      maxlength="2000"
                                      class="w-full rounded-md border-gray-300">{{ old('notes') }}</textarea>
                        </div>
                    </div>
                </div>

                <div class="bg-white p-6 shadow-sm sm:rounded-lg mb-6">
                    <div class="flex items-center justify-between mb-5">
                        <h3 class="text-lg font-semibold">Transfer Products</h3>

                        <button type="button"
                                id="add-item"
                                class="px-3 py-2 bg-indigo-600 text-white rounded-md hover:bg-indigo-700">
                            + Add Product
                        </button>
                    </div>

                    @if ($products->isEmpty())
                        <p class="text-red-600">
                            No active products are available. Activate or create a product first.
                        </p>
                    @endif

                    <div id="items-container" class="space-y-4">
                        <div class="grid grid-cols-1 md:grid-cols-12 gap-3 items-end transfer-item">
                            <div class="md:col-span-8">
                                <label class="block text-sm font-medium text-gray-700 mb-1">
                                    Product
                                </label>

                                <select name="items[0][product_id]"
                                        required
                                        class="w-full rounded-md border-gray-300">
                                    <option value="">Select Product</option>

                                    @foreach ($products as $product)
                                        <option value="{{ $product->id }}">
                                            {{ $product->sku }} - {{ $product->name }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="md:col-span-3">
                                <label class="block text-sm font-medium text-gray-700 mb-1">
                                    Quantity
                                </label>

                                <input type="number"
                                       name="items[0][quantity]"
                                       min="0.0001"
                                       max="99999999.9999"
                                       step="0.0001"
                                       required
                                       class="w-full rounded-md border-gray-300">
                            </div>

                            <div class="md:col-span-1">
                                <button type="button"
                                        class="remove-item w-full px-2 py-2 bg-red-100 text-red-700 rounded-md">
                                    X
                                </button>
                            </div>
                        </div>
                    </div>

                    <p class="text-sm text-gray-500 mt-4">
                        Each product can only appear once in a transfer. Available stock is checked during dispatch.
                    </p>
                </div>

                <div class="flex gap-3">
                    <button type="submit"
                            class="px-5 py-2 bg-indigo-600 text-white rounded-md hover:bg-indigo-700">
                        Create Draft Transfer
                    </button>

                    <a href="{{ route('transfers.index') }}"
                       class="px-5 py-2 bg-gray-200 text-gray-800 rounded-md">
                        Cancel
                    </a>
                </div>
            </form>

        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const container = document.getElementById('items-container');
            const addButton = document.getElementById('add-item');

            let itemIndex = 1;

            const productOptions = @json(
                $products->map(fn ($product) => [
                    'id' => $product->id,
                    'label' => $product->sku . ' - ' . $product->name,
                ])->values()
            );

            function addItem() {
                const row = document.createElement('div');

                row.className = 'grid grid-cols-1 md:grid-cols-12 gap-3 items-end transfer-item';

                let options = '<option value="">Select Product</option>';

                productOptions.forEach(function (product) {
                    options += `<option value="${product.id}">${product.label}</option>`;
                });

                row.innerHTML = `
                    <div class="md:col-span-8">
                        <label class="block text-sm font-medium text-gray-700 mb-1">Product</label>
                        <select name="items[${itemIndex}][product_id]"
                                required
                                class="w-full rounded-md border-gray-300">
                            ${options}
                        </select>
                    </div>

                    <div class="md:col-span-3">
                        <label class="block text-sm font-medium text-gray-700 mb-1">Quantity</label>
                        <input type="number"
                               name="items[${itemIndex}][quantity]"
                               min="0.0001"
                               max="99999999.9999"
                               step="0.0001"
                               required
                               class="w-full rounded-md border-gray-300">
                    </div>

                    <div class="md:col-span-1">
                        <button type="button"
                                class="remove-item w-full px-2 py-2 bg-red-100 text-red-700 rounded-md">
                            X
                        </button>
                    </div>
                `;

                container.appendChild(row);
                itemIndex++;
            }

            addButton.addEventListener('click', addItem);

            container.addEventListener('click', function (event) {
                if (event.target.classList.contains('remove-item')) {
                    const rows = container.querySelectorAll('.transfer-item');

                    if (rows.length > 1) {
                        event.target.closest('.transfer-item').remove();
                    }
                }
            });
        });
    </script>
</x-app-layout>
