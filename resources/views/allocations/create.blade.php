<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            {{ __('Issue Stock') }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-2xl mx-auto sm:px-6 lg:px-8">
            <form method="GET" action="{{ route('allocations.preview') }}" class="bg-white shadow sm:rounded-lg p-6 space-y-4">
                <p class="text-sm text-gray-600">
                    The system chooses the batches for you. You can check them before anything is issued.
                </p>

                <div>
                    <x-input-label for="product_id" value="Product" />
                    <select id="product_id" name="product_id" required class="block mt-1 w-full border-gray-300 rounded-md shadow-sm">
                        <option value="">Select a product</option>
                        @foreach ($products as $p)
                            <option value="{{ $p->id }}" @selected(old('product_id') == $p->id)>
                                {{ $p->sku }} - {{ $p->name }} ({{ strtoupper($p->allocation_method) }})
                            </option>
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
                    <x-input-label for="location_id" value="Storage location" />
                    <select id="location_id" name="location_id" class="block mt-1 w-full border-gray-300 rounded-md shadow-sm">
                        <option value="">Unassigned (not in a location)</option>
                        @foreach ($warehouses as $w)
                            <optgroup label="{{ $w->name }}">
                                @foreach ($w->locations as $location)
                                    <option value="{{ $location->id }}" @selected(old('location_id') == $location->id)>{{ $location->label() }}</option>
                                @endforeach
                            </optgroup>
                        @endforeach
                    </select>
                    <x-input-error :messages="$errors->get('location_id')" class="mt-2" />
                </div>
                <div>
                    <x-input-label for="quantity" value="Quantity to issue" />
                    <x-text-input id="quantity" type="number" step="1" min="1" name="quantity"
                                  class="block mt-1 w-full" :value="old('quantity')" required />
                    <x-input-error :messages="$errors->get('quantity')" class="mt-2" />
                    <x-input-error :messages="$errors->get('code')" class="mt-2" />
                </div>

                <div>
                    <x-input-label for="notes" value="Notes (optional)" />
                    <textarea id="notes" name="notes" rows="3" maxlength="1000" class="block mt-1 w-full border-gray-300 rounded-md shadow-sm">{{ old('notes') }}</textarea>
                    <x-input-error :messages="$errors->get('notes')" class="mt-2" />
                </div>

                <div class="flex items-center gap-4">
                    <x-primary-button>Preview batches</x-primary-button>
                    <a href="{{ route('batches.index') }}" class="text-sm text-gray-600 underline">Cancel</a>
                </div>
            </form>
        </div>
    </div>
</x-app-layout>