<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">
                Low-Stock Alerts
            </h2>
            <div class="flex items-center gap-2">
                <a href="{{ route('reorder-planning.index') }}">
                    <x-secondary-button type="button">Reorder planning</x-secondary-button>
                </a>
                <a href="{{ route('reorder-rules.index') }}">
                    <x-secondary-button type="button">Reorder rules</x-secondary-button>
                </a>
                @if (auth()->user()->canManageAlerts())
                    <a href="{{ route('reorder-rules.create') }}">
                        <x-primary-button type="button">New reorder rule</x-primary-button>
                    </a>
                @endif
            </div>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
            <x-flash-status />

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div class="bg-white shadow-sm sm:rounded-lg p-5">
                    <div class="text-sm text-gray-500">Active low-stock alerts</div>
                    <div class="mt-1 text-2xl font-semibold {{ $counts['active'] > 0 ? 'text-red-600' : 'text-green-700' }}">
                        {{ $counts['active'] }}
                    </div>
                </div>
                <div class="bg-white shadow-sm sm:rounded-lg p-5">
                    <div class="text-sm text-gray-500">Resolved alerts</div>
                    <div class="mt-1 text-2xl font-semibold text-gray-900">
                        {{ $counts['resolved'] }}
                    </div>
                </div>
            </div>

            <form method="GET" action="{{ route('alerts.index') }}" class="bg-white shadow-sm sm:rounded-lg p-4 grid grid-cols-1 md:grid-cols-4 gap-4 items-end">
                <div>
                    <x-input-label for="warehouse_id" value="Warehouse" />
                    <select id="warehouse_id" name="warehouse_id" class="mt-1 block w-full border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm">
                        <option value="">All warehouses</option>
                        @foreach ($warehouses as $warehouse)
                            <option value="{{ $warehouse->id }}" @selected((string) ($filters['warehouse_id'] ?? '') === (string) $warehouse->id)>
                                {{ $warehouse->code }} - {{ $warehouse->name }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <x-input-label for="product_id" value="Product" />
                    <select id="product_id" name="product_id" class="mt-1 block w-full border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm">
                        <option value="">All products</option>
                        @foreach ($products as $product)
                            <option value="{{ $product->id }}" @selected((string) ($filters['product_id'] ?? '') === (string) $product->id)>
                                {{ $product->sku }} - {{ $product->name }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <x-input-label for="status" value="Status" />
                    <select id="status" name="status" class="mt-1 block w-full border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm">
                        <option value="">All statuses</option>
                        <option value="active" @selected(($filters['status'] ?? '') === 'active')>Active</option>
                        <option value="resolved" @selected(($filters['status'] ?? '') === 'resolved')>Resolved</option>
                    </select>
                </div>

                <div class="flex items-center gap-2">
                    <x-primary-button>Filter</x-primary-button>
                    <a href="{{ route('alerts.index') }}" class="text-sm text-gray-600 hover:text-gray-900">Reset</a>
                </div>
            </form>

            <div class="bg-white shadow-sm sm:rounded-lg overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                        <tr>
                            <th class="px-4 py-3">Product</th>
                            <th class="px-4 py-3">Warehouse</th>
                            <th class="px-4 py-3 text-right">Available Stock</th>
                            <th class="px-4 py-3 text-right">Minimum Level</th>
                            <th class="px-4 py-3 text-right">Shortfall</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3">Triggered</th>
                            <th class="px-4 py-3">Resolved</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($alerts as $alert)
                            @php($shortfall = max(0, $alert->min_level - $alert->current_stock))
                            <tr>
                                <td class="px-4 py-3 font-medium text-gray-900">
                                    {{ $alert->product->sku }} &ndash; {{ $alert->product->name }}
                                </td>
                                <td class="px-4 py-3">{{ $alert->warehouse->code }} &ndash; {{ $alert->warehouse->name }}</td>
                                <td class="px-4 py-3 text-right {{ $alert->isActive() ? 'text-red-600 font-semibold' : '' }}">
                                    {{ $alert->current_stock }}
                                </td>
                                <td class="px-4 py-3 text-right">{{ $alert->min_level }}</td>
                                <td class="px-4 py-3 text-right">
                                    {{ $shortfall > 0 ? $shortfall : 0 }}
                                </td>
                                <td class="px-4 py-3">
                                    <span class="inline-flex rounded-full px-2 py-0.5 text-xs font-semibold {{ $alert->isActive() ? 'bg-red-100 text-red-800' : 'bg-green-100 text-green-800' }}">
                                        {{ ucfirst($alert->status) }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap text-gray-600">
                                    {{ $alert->triggered_at->format('d M Y, H:i') }}
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap text-gray-600">
                                    {{ $alert->resolved_at ? $alert->resolved_at->format('d M Y, H:i') : '—' }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="px-4 py-8 text-center text-gray-500">No low-stock alerts found.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            {{ $alerts->links() }}
        </div>
    </div>
</x-app-layout>
