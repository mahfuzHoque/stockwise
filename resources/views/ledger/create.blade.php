<x-app-layout>
    <x-slot name="header">
        <h2 class="text-xl font-semibold text-gray-800">Record issue or adjustment</h2>
    </x-slot>
    <div class="mx-auto max-w-3xl px-4 py-8 text-sm sm:px-6">
        <form method="POST" action="{{ route('ledger.store') }}" class="space-y-5 rounded-lg bg-white p-6 shadow-sm">
            @csrf
            @foreach ([
                'type' => ['Type', ['issue' => 'Issue (stock used or sent out)', 'adjustment' => 'Adjustment (correction)']],
                'direction' => ['Direction (adjustments only)', ['decrease' => 'Decrease stock', 'increase' => 'Increase stock']],
                'product_id' => ['Product', $products->mapWithKeys(fn ($product) => [$product->id => "{$product->sku} - {$product->name}"])],
                'warehouse_id' => ['Warehouse', $warehouses->pluck('name', 'id')],
            ] as $field => [$label, $options])
                <div>
                    <x-input-label :for="$field" :value="$label" />
                    <select id="{{ $field }}" name="{{ $field }}" @required($field !== 'direction') class="mt-1 w-full rounded-md border-gray-300 text-sm">
                        <option value="">Choose...</option>
                        @foreach ($options as $value => $text)
                            <option value="{{ $value }}" @selected((string) old($field) === (string) $value)>{{ $text }}</option>
                        @endforeach
                    </select>
                    <x-input-error :messages="$errors->get($field)" class="mt-2" />
                </div>
            @endforeach
            <div>
                <x-input-label for="location_id" value="Storage location (optional)" />
                <select id="location_id" name="location_id" class="mt-1 w-full rounded-md border-gray-300 text-sm">
                    <option value="">Unassigned</option>
                    @foreach ($warehouses as $warehouse)
                        <optgroup label="{{ $warehouse->name }}">
                            @foreach ($warehouse->locations as $location)
                                <option value="{{ $location->id }}" @selected((string) old('location_id') === (string) $location->id)>{{ $location->label() }}</option>
                            @endforeach
                        </optgroup>
                    @endforeach
                </select>
                <x-input-error :messages="$errors->get('location_id')" class="mt-2" />
            </div>
            <div>
                <x-input-label for="quantity" value="Quantity" />
                <x-text-input id="quantity" name="quantity" type="number" min="1" step="1" class="mt-1 w-40" :value="old('quantity')" required />
                <x-input-error :messages="$errors->get('quantity')" class="mt-2" />
            </div>
            <div>
                <x-input-label for="notes" value="Notes" />
                <textarea id="notes" name="notes" rows="2" maxlength="2000" class="mt-1 w-full rounded-md border-gray-300 text-sm">{{ old('notes') }}</textarea>
            </div>
            <p class="text-gray-600">Receive goods through a purchase order or the warehouse's opening stock form.</p>
            <x-primary-button>Post entry</x-primary-button>
        </form>
    </div>
</x-app-layout>
