<form method="POST" action="{{ $action }}" class="space-y-6">
    @csrf
    @if ($method !== 'POST')
        @method($method)
    @endif

    <div>
        <x-input-label for="product_id" value="Product *" />
        <select id="product_id" name="product_id" required class="mt-1 block w-full border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm">
            <option value="">Choose a product...</option>
            @foreach ($products as $product)
                <option value="{{ $product->id }}" @selected((string) old('product_id', $rule->product_id) === (string) $product->id)>
                    {{ $product->sku }} - {{ $product->name }}
                </option>
            @endforeach
        </select>
        <x-input-error :messages="$errors->get('product_id')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="warehouse_id" value="Warehouse *" />
        <select id="warehouse_id" name="warehouse_id" required class="mt-1 block w-full border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm">
            <option value="">Choose a warehouse...</option>
            @foreach ($warehouses as $warehouse)
                <option value="{{ $warehouse->id }}" @selected((string) old('warehouse_id', $rule->warehouse_id) === (string) $warehouse->id)>
                    {{ $warehouse->code }} - {{ $warehouse->name }}
                </option>
            @endforeach
        </select>
        <x-input-error :messages="$errors->get('warehouse_id')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="min_level" value="Minimum stock level *" />
        <x-text-input id="min_level" name="min_level" type="number" min="0" step="1" class="mt-1 block w-full sm:w-48" :value="old('min_level', $rule->min_level)" required />
        <x-input-error :messages="$errors->get('min_level')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="max_level" value="Maximum stock level (needed for reorder planning)" />
        <x-text-input id="max_level" name="max_level" type="number" min="1" step="1" class="mt-1 block w-full sm:w-48" :value="old('max_level', $rule->max_level)" />
        <x-input-error :messages="$errors->get('max_level')" class="mt-2" />
    </div>

    <div class="flex items-center gap-3">
        <x-primary-button>{{ $submitLabel }}</x-primary-button>
        <a href="{{ route('reorder-rules.index') }}" class="text-sm text-gray-600 hover:text-gray-900">Cancel</a>
    </div>
</form>
