<x-app-layout>
    <x-slot name="header">
        <h2 class="text-xl font-semibold text-gray-800">{{ $order->exists ? "Edit draft PO-{$order->id}" : 'New purchase order' }}</h2>
    </x-slot>

    <div class="mx-auto max-w-4xl space-y-5 px-4 py-8 text-sm sm:px-6">
        @if ($errors->any())
            <ul role="alert" class="list-inside list-disc rounded-md bg-red-50 p-4 text-red-800">
                @foreach ($errors->all() as $message)
                    <li>{{ $message }}</li>
                @endforeach
            </ul>
        @endif

        @if (! $supplier)
            @if ($suppliers->isEmpty())
                <p class="text-gray-600">No active suppliers are available.</p>
            @endif
            <form method="GET" action="{{ route('purchase-orders.create') }}" class="flex flex-wrap items-end gap-4 rounded-lg bg-white p-6 shadow-sm">
                <div class="min-w-0 flex-1">
                    <x-input-label for="supplier" value="Supplier" />
                    <select id="supplier" name="supplier_id" required class="mt-1 w-full rounded-md border-gray-300 text-sm">
                        <option value="">Select a supplier</option>
                        @foreach ($suppliers as $option)
                            <option value="{{ $option->id }}">{{ $option->name }}</option>
                        @endforeach
                    </select>
                </div>
                <x-secondary-button type="submit">Load products</x-secondary-button>
            </form>
        @elseif (! $order->exists)
            <a class="font-medium text-indigo-700 hover:underline" href="{{ route('purchase-orders.create') }}">Change supplier</a>
        @endif

        @if ($supplier && ! $supplier->isActive())
            <p class="rounded-lg bg-white p-6">This supplier is inactive. The draft cannot be updated.</p>
        @elseif ($supplier && $products->isEmpty())
            <p class="rounded-lg bg-white p-6">No active products are linked to {{ $supplier->name }}.</p>
        @elseif ($supplier && $warehouses->isEmpty())
            <p class="rounded-lg bg-white p-6">An active warehouse is required to save a draft.</p>
        @elseif ($supplier)
            <form method="POST" action="{{ $order->exists ? route('purchase-orders.update', $order) : route('purchase-orders.store') }}" class="space-y-5 rounded-lg bg-white p-6 shadow-sm">
                @csrf
                @if ($order->exists)
                    @method('PUT')
                @endif
                <input type="hidden" name="supplier_id" value="{{ $supplier->id }}">
                <h3 class="text-lg font-semibold">{{ $supplier->name }}</h3>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <x-input-label for="warehouse_id" value="Destination warehouse" />
                        <select name="warehouse_id" id="warehouse_id" required class="mt-1 w-full rounded-md border-gray-300 text-sm">
                            <option value="">Select a warehouse</option>
                            @foreach ($warehouses as $warehouse)
                                <option value="{{ $warehouse->id }}" @selected(old('warehouse_id', $order->warehouse_id) == $warehouse->id)>{{ $warehouse->name }} ({{ $warehouse->code }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <x-input-label for="expected_delivery_date" value="Expected delivery (optional)" />
                        <x-text-input id="expected_delivery_date" name="expected_delivery_date" type="date" class="mt-1 w-full text-sm" :value="old('expected_delivery_date', $order->expected_delivery_date?->toDateString())" />
                    </div>
                </div>

                <p class="text-gray-600">Enter whole units for the products you want. Leave a quantity blank to omit or remove that product.</p>
                @if ($removed)
                    <p role="alert" class="text-amber-800">Saving will remove {{ $removed }} unavailable item(s) from this draft.</p>
                @endif
                <div class="overflow-x-auto">
                    <table class="w-full text-right">
                        <thead class="bg-gray-50 text-xs uppercase text-gray-600">
                            <tr><th class="p-3 text-left">Product</th><th class="p-3">Unit price</th><th class="p-3">Quantity</th></tr>
                        </thead>
                        <tbody class="divide-y">
                            @foreach ($products as $product)
                                <tr>
                                    <td class="p-3 text-left">
                                        <label for="qty-{{ $product->id }}">{{ $product->name }} ({{ $product->sku }})</label>
                                        <div class="text-xs text-gray-500">{{ $product->unit_of_measure }}</div>
                                    </td>
                                    <td class="p-3 tabular-nums">{{ $lines->get($product->id)?->unit_price ?? $product->pivot->agreed_price }}</td>
                                    <td class="p-3">
                                        <x-text-input id="qty-{{ $product->id }}" name="quantities[{{ $product->id }}]" type="number" min="1" max="99999999" step="1" class="w-28 text-right text-sm"
                                            :value="old('quantities.'.$product->id, $lines->get($product->id)?->ordered_quantity)" />
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <x-primary-button>Save draft</x-primary-button>
            </form>
        @endif
        <a href="{{ route('purchase-orders.index') }}" class="inline-block font-medium text-indigo-700 hover:underline">All purchase orders</a>
    </div>
</x-app-layout>
