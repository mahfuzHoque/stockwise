
@csrf

<div class="grid grid-cols-1 md:grid-cols-2 gap-6">

    <div>
        <x-input-label for="sku" value="SKU" />
        <x-text-input id="sku" name="sku" type="text"
            class="mt-1 block w-full"
            :value="old('sku', $product?->sku)"
            required maxlength="100" />
        <x-input-error :messages="$errors->get('sku')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="name" value="Product Name" />
        <x-text-input id="name" name="name" type="text"
            class="mt-1 block w-full"
            :value="old('name', $product?->name)"
            required maxlength="150" />
        <x-input-error :messages="$errors->get('name')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="category" value="Category" />
        <x-text-input id="category" name="category" type="text"
            class="mt-1 block w-full"
            :value="old('category', $product?->category)"
            required maxlength="100" />
        <x-input-error :messages="$errors->get('category')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="unit_of_measure" value="Unit of Measure" />
        <x-text-input id="unit_of_measure" name="unit_of_measure" type="text"
            class="mt-1 block w-full"
            placeholder="e.g. Piece, Kg, Box"
            :value="old('unit_of_measure', $product?->unit_of_measure)"
            required maxlength="50" />
        <x-input-error :messages="$errors->get('unit_of_measure')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="unit_cost" value="Unit Cost" />
        <x-text-input id="unit_cost" name="unit_cost" type="number"
            step="0.0001" min="0"
            class="mt-1 block w-full"
            :value="old('unit_cost', $product?->unit_cost ?? '0.0000')"
            required />
        <x-input-error :messages="$errors->get('unit_cost')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="minimum_stock_level" value="Minimum Stock Level" />
        <x-text-input id="minimum_stock_level" name="minimum_stock_level"
            type="number" min="0" step="1"
            class="mt-1 block w-full"
            :value="old('minimum_stock_level', $product?->minimum_stock_level ?? 0)"
            required />
        <x-input-error :messages="$errors->get('minimum_stock_level')" class="mt-2" />
    </div>

    
    <div>
        <x-input-label for="status" value="Status" />
        <select id="status" name="status"
            class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
            required>
            @foreach (['active', 'inactive', 'discontinued'] as $status)
                <option value="{{ $status }}"
                    @selected(old('status', $product?->status ?? 'active') === $status)>
                    {{ ucfirst($status) }}
                </option>
            @endforeach
        </select>
        <x-input-error :messages="$errors->get('status')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="allocation_method" value="Batch Allocation Method" />
        <select id="allocation_method" name="allocation_method"
            class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
            required>
            @foreach (['fifo' => 'FIFO - oldest received first', 'fefo' => 'FEFO - earliest expiry first'] as $value => $label)
                <option value="{{ $value }}"
                    @selected(old('allocation_method', $product?->allocation_method ?? 'fifo') === $value)>
                    {{ $label }}
                </option>
            @endforeach
        </select>
        <x-input-error :messages="$errors->get('allocation_method')" class="mt-2" />
    </div>



    <div class="md:col-span-2">
        <x-input-label for="description" value="Description" />
        <textarea id="description" name="description" rows="4"
            maxlength="2000"
            class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">{{ old('description', $product?->description) }}</textarea>
        <x-input-error :messages="$errors->get('description')" class="mt-2" />
    </div>

</div>

<div class="flex items-center gap-4 mt-6">
    <x-primary-button>
        {{ $buttonText }}
    </x-primary-button>

    <a href="{{ route('products.index') }}"
       class="text-gray-600 hover:text-gray-900">
        Cancel
    </a>
</div>
