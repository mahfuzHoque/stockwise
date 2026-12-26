<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">
                Stock Availability
            </h2>
            <span class="text-sm text-gray-500">
                Available = On Hand &minus; Reserved &minus; Allocated
            </span>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
            <x-flash-status />

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <div class="bg-white shadow-sm sm:rounded-lg p-5">
                    <div class="text-sm text-gray-500">Total On Hand</div>
                    <div class="mt-1 text-2xl font-semibold text-gray-900">
                        {{ rtrim(rtrim(number_format($summary['total_on_hand'], 4, '.', ','), '0'), '.') }}
                    </div>
                </div>
                <div class="bg-white shadow-sm sm:rounded-lg p-5">
                    <div class="text-sm text-gray-500">Total Reserved</div>
                    <div class="mt-1 text-2xl font-semibold text-amber-700">
                        {{ rtrim(rtrim(number_format($summary['total_reserved'], 4, '.', ','), '0'), '.') }}
                    </div>
                </div>
                <div class="bg-white shadow-sm sm:rounded-lg p-5">
                    <div class="text-sm text-gray-500">Total Allocated</div>
                    <div class="mt-1 text-2xl font-semibold text-indigo-700">
                        {{ rtrim(rtrim(number_format($summary['total_allocated'], 4, '.', ','), '0'), '.') }}
                    </div>
                </div>
                <div class="bg-white shadow-sm sm:rounded-lg p-5">
                    <div class="text-sm text-gray-500">Total Available</div>
                    <div class="mt-1 text-2xl font-semibold text-green-700">
                        {{ rtrim(rtrim(number_format($summary['total_available'], 4, '.', ','), '0'), '.') }}
                    </div>
                </div>
            </div>

            <div class="bg-white shadow-sm sm:rounded-lg p-6 space-y-4">
                <div>
                    <h3 class="text-lg font-medium text-gray-900">Check Request Against Available Stock</h3>
                    <p class="mt-1 text-sm text-gray-600">
                        Validate an issue, transfer, or reservation quantity before processing. Requests exceeding available stock are rejected.
                    </p>
                </div>

                <form method="POST" action="{{ route('stock-availability.check') }}" class="grid grid-cols-1 md:grid-cols-5 gap-4 items-end">
                    @csrf
                    <div>
                        <x-input-label for="check_product_id" value="Product *" />
                        <select id="check_product_id" name="product_id" required class="mt-1 block w-full border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm">
                            <option value="">Choose product...</option>
                            @foreach ($products as $product)
                                <option value="{{ $product->id }}" @selected((string) old('product_id', $filters['product_id']) === (string) $product->id)>
                                    {{ $product->sku }} - {{ $product->name }}
                                </option>
                            @endforeach
                        </select>
                        <x-input-error :messages="$errors->get('product_id')" class="mt-2" />
                    </div>

                    <div>
                        <x-input-label for="check_warehouse_id" value="Warehouse *" />
                        <select id="check_warehouse_id" name="warehouse_id" required class="mt-1 block w-full border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm">
                            <option value="">Choose warehouse...</option>
                            @foreach ($warehouses as $warehouse)
                                <option value="{{ $warehouse->id }}" @selected((string) old('warehouse_id', $filters['warehouse_id']) === (string) $warehouse->id)>
                                    {{ $warehouse->code }} - {{ $warehouse->name }}
                                </option>
                            @endforeach
                        </select>
                        <x-input-error :messages="$errors->get('warehouse_id')" class="mt-2" />
                    </div>

                    <div>
                        <x-input-label for="check_request_type" value="Request Type *" />
                        <select id="check_request_type" name="request_type" required class="mt-1 block w-full border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm">
                            @foreach ($requestTypes as $typeValue => $typeLabel)
                                <option value="{{ $typeValue }}" @selected(old('request_type', 'issue') === $typeValue)>
                                    {{ $typeLabel }}
                                </option>
                            @endforeach
                        </select>
                        <x-input-error :messages="$errors->get('request_type')" class="mt-2" />
                    </div>

                    <div>
                        <x-input-label for="check_quantity" value="Requested Quantity *" />
                        <x-text-input id="check_quantity" name="quantity" type="number" step="0.0001" min="0.0001" class="mt-1 block w-full" :value="old('quantity')" required />
                        <x-input-error :messages="$errors->get('quantity')" class="mt-2" />
                    </div>

                    <div>
                        <x-primary-button class="w-full justify-center">Check Availability</x-primary-button>
                    </div>
                </form>

                @if ($checkResult)
                    <div class="rounded-md border p-4 {{ $checkResult['is_allowed'] ? 'bg-green-50 border-green-200 text-green-900' : 'bg-red-50 border-red-200 text-red-900' }}">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="font-semibold">
                                {{ $checkResult['is_allowed'] ? 'Approved' : 'Rejected' }} &mdash; {{ $checkResult['request_type_label'] }} Request
                            </div>
                            <span class="text-xs font-medium">
                                {{ $checkResult['product_label'] }} @ {{ $checkResult['warehouse_label'] }}
                            </span>
                        </div>
                        <p class="mt-1 text-sm">{{ $checkResult['message'] }}</p>
                        <div class="mt-3 grid grid-cols-2 sm:grid-cols-5 gap-3 text-xs">
                            <div class="rounded bg-white/70 p-2">
                                <div class="text-gray-500">On Hand</div>
                                <div class="font-semibold text-gray-900">{{ rtrim(rtrim(number_format($checkResult['on_hand'], 4, '.', ','), '0'), '.') }}</div>
                            </div>
                            <div class="rounded bg-white/70 p-2">
                                <div class="text-gray-500">Reserved</div>
                                <div class="font-semibold text-gray-900">{{ rtrim(rtrim(number_format($checkResult['reserved'], 4, '.', ','), '0'), '.') }}</div>
                            </div>
                            <div class="rounded bg-white/70 p-2">
                                <div class="text-gray-500">Allocated</div>
                                <div class="font-semibold text-gray-900">{{ rtrim(rtrim(number_format($checkResult['allocated'], 4, '.', ','), '0'), '.') }}</div>
                            </div>
                            <div class="rounded bg-white/70 p-2">
                                <div class="text-gray-500">Available</div>
                                <div class="font-semibold text-gray-900">{{ rtrim(rtrim(number_format($checkResult['available'], 4, '.', ','), '0'), '.') }}</div>
                            </div>
                            <div class="rounded bg-white/70 p-2">
                                <div class="text-gray-500">Requested</div>
                                <div class="font-semibold text-gray-900">{{ rtrim(rtrim(number_format($checkResult['requested_quantity'], 4, '.', ','), '0'), '.') }}</div>
                            </div>
                        </div>
                    </div>
                @elseif ($lookup)
                    <div class="rounded-md border border-indigo-200 bg-indigo-50 p-4 text-indigo-900">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="font-semibold">
                                {{ $lookup['product']->sku }} &ndash; {{ $lookup['product']->name }} @ {{ $lookup['warehouse']->code }} &ndash; {{ $lookup['warehouse']->name }}
                            </div>
                            <div class="text-sm font-semibold">
                                Available: {{ rtrim(rtrim(number_format($lookup['available'], 4, '.', ','), '0'), '.') }} {{ $lookup['product']->unit_of_measure }}
                            </div>
                        </div>
                        <p class="mt-1 text-xs text-indigo-800">
                            On Hand ({{ rtrim(rtrim(number_format($lookup['on_hand'], 4, '.', ','), '0'), '.') }})
                            &minus; Reserved ({{ rtrim(rtrim(number_format($lookup['reserved'], 4, '.', ','), '0'), '.') }})
                            &minus; Allocated ({{ rtrim(rtrim(number_format($lookup['allocated'], 4, '.', ','), '0'), '.') }})
                            = Available ({{ rtrim(rtrim(number_format($lookup['available'], 4, '.', ','), '0'), '.') }})
                        </p>
                    </div>
                @endif
            </div>

            <form method="GET" action="{{ route('stock-availability.index') }}" class="bg-white shadow-sm sm:rounded-lg p-4 grid grid-cols-1 md:grid-cols-5 gap-4 items-end">
                <div>
                    <x-input-label for="filter_search" value="Search" />
                    <x-text-input id="filter_search" name="search" type="search" class="mt-1 block w-full" placeholder="SKU, product, warehouse..." :value="$filters['search']" />
                </div>
                <div>
                    <x-input-label for="filter_product_id" value="Product" />
                    <select id="filter_product_id" name="product_id" class="mt-1 block w-full border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm">
                        <option value="">All products</option>
                        @foreach ($products as $product)
                            <option value="{{ $product->id }}" @selected((string) $filters['product_id'] === (string) $product->id)>
                                {{ $product->sku }} - {{ $product->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <x-input-label for="filter_warehouse_id" value="Warehouse" />
                    <select id="filter_warehouse_id" name="warehouse_id" class="mt-1 block w-full border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm">
                        <option value="">All warehouses</option>
                        @foreach ($warehouses as $warehouse)
                            <option value="{{ $warehouse->id }}" @selected((string) $filters['warehouse_id'] === (string) $warehouse->id)>
                                {{ $warehouse->code }} - {{ $warehouse->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <x-input-label for="filter_availability" value="Availability" />
                    <select id="filter_availability" name="availability" class="mt-1 block w-full border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm">
                        <option value="">All stock</option>
                        <option value="in_stock" @selected($filters['availability'] === 'in_stock')>Available (&gt; 0)</option>
                        <option value="out_of_stock" @selected($filters['availability'] === 'out_of_stock')>Unavailable (0)</option>
                    </select>
                </div>
                <div class="flex items-center gap-2">
                    <x-primary-button>Filter</x-primary-button>
                    <a href="{{ route('stock-availability.index') }}" class="text-sm text-gray-600 hover:text-gray-900">Reset</a>
                </div>
            </form>

            <div class="bg-white shadow-sm sm:rounded-lg overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                        <tr>
                            <th class="px-4 py-3">SKU</th>
                            <th class="px-4 py-3">Product</th>
                            <th class="px-4 py-3">Warehouse</th>
                            <th class="px-4 py-3 text-right">On Hand</th>
                            <th class="px-4 py-3 text-right">Reserved</th>
                            <th class="px-4 py-3 text-right">Allocated</th>
                            <th class="px-4 py-3 text-right">Available</th>
                            <th class="px-4 py-3">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($balances as $balance)
                            @php($available = $balance->availableQuantity())
                            <tr>
                                <td class="px-4 py-3 font-medium text-gray-900">{{ $balance->product->sku }}</td>
                                <td class="px-4 py-3">{{ $balance->product->name }}</td>
                                <td class="px-4 py-3">{{ $balance->warehouse->code }} &ndash; {{ $balance->warehouse->name }}</td>
                                <td class="px-4 py-3 text-right">{{ rtrim(rtrim(number_format((float) $balance->on_hand, 4, '.', ','), '0'), '.') }}</td>
                                <td class="px-4 py-3 text-right">{{ rtrim(rtrim(number_format((float) $balance->reserved, 4, '.', ','), '0'), '.') }}</td>
                                <td class="px-4 py-3 text-right">{{ rtrim(rtrim(number_format((float) $balance->allocated, 4, '.', ','), '0'), '.') }}</td>
                                <td class="px-4 py-3 text-right font-semibold {{ $available > 0 ? 'text-green-700' : 'text-red-600' }}">
                                    {{ rtrim(rtrim(number_format($available, 4, '.', ','), '0'), '.') }}
                                </td>
                                <td class="px-4 py-3">
                                    <span class="inline-flex rounded-full px-2 py-0.5 text-xs font-semibold {{ $available > 0 ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800' }}">
                                        {{ $available > 0 ? 'Available' : 'Out of Stock' }}
                                    </span>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="px-4 py-8 text-center text-gray-500">No stock balances match the current filters.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            {{ $balances->links() }}
        </div>
    </div>
</x-app-layout>
