<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            {{ __('Record Batch') }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-2xl mx-auto sm:px-6 lg:px-8">
            <form method="POST" action="{{ route('batches.store') }}" class="bg-white shadow sm:rounded-lg p-6 space-y-4">
                @csrf

                <div>
                    <x-input-label for="product_id" value="Product" />
                    <select id="product_id" name="product_id" required class="block mt-1 w-full border-gray-300 rounded-md shadow-sm">
                        <option value="">Select a product</option>
                        @foreach ($products as $p)
                            <option value="{{ $p->id }}" @selected(old('product_id') == $p->id)>{{ $p->sku }} - {{ $p->name }}</option>
                        @endforeach
                    </select>
                    <x-input-error :messages="$errors->get('product_id')" class="mt-2" />
                </div>

                <div>
                    <x-input-label for="warehouse_id" value="Warehouse" />
                    <select id="warehouse_id" name="warehouse_id" required class="block mt-1 w-full border-gray-300 rounded-md shadow-sm">
                        <option value="">Select a warehouse</option>
                        @foreach ($warehouses as $w)
                            <option value="{{ $w->id }}" @selected(old('warehouse_id') == $w->id)>{{ $w->name }}</option>
                        @endforeach
                    </select>
                    <x-input-error :messages="$errors->get('warehouse_id')" class="mt-2" />
                </div>

                <div>
                    <x-input-label for="lot_number" value="Lot number" />
                    <x-text-input id="lot_number" name="lot_number" class="block mt-1 w-full" :value="old('lot_number')" required />
                    <x-input-error :messages="$errors->get('lot_number')" class="mt-2" />
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <x-input-label for="received_date" value="Received date" />
                        <x-text-input id="received_date" type="date" name="received_date" class="block mt-1 w-full"
                                      :value="old('received_date', now()->format('Y-m-d'))" required />
                        <x-input-error :messages="$errors->get('received_date')" class="mt-2" />
                    </div>
                    <div>
                        <x-input-label for="expiry_date" value="Expiry date (leave empty if none)" />
                        <x-text-input id="expiry_date" type="date" name="expiry_date" class="block mt-1 w-full" :value="old('expiry_date')" />
                        <x-input-error :messages="$errors->get('expiry_date')" class="mt-2" />
                    </div>
                </div>

                <div>
                    <x-input-label for="quantity_received" value="Quantity received" />
                    <x-text-input id="quantity_received" type="number" step="0.0001" min="0" name="quantity_received"
                                  class="block mt-1 w-full" :value="old('quantity_received')" required />
                    <x-input-error :messages="$errors->get('quantity_received')" class="mt-2" />
                </div>

                <div>
                    <x-input-label for="notes" value="Notes" />
                    <textarea id="notes" name="notes" rows="3" class="block mt-1 w-full border-gray-300 rounded-md shadow-sm">{{ old('notes') }}</textarea>
                    <x-input-error :messages="$errors->get('notes')" class="mt-2" />
                </div>

                <div class="flex items-center gap-4">
                    <x-primary-button>Save batch</x-primary-button>
                    <a href="{{ route('batches.index') }}" class="text-sm text-gray-600 underline">Cancel</a>
                </div>
            </form>
        </div>
    </div>
</x-app-layout>