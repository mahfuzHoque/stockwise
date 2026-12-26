<div class="bg-white shadow-sm sm:rounded-lg overflow-hidden">
    <div class="flex items-center justify-between border-b border-gray-100 px-6 py-4">
        <div>
            <h3 class="text-base font-semibold text-gray-900">Low-Stock Alerts</h3>
            <p class="text-xs text-gray-500">Active breaches where available stock is below minimum level</p>
        </div>
        <div class="flex items-center gap-3 text-sm">
            <a href="{{ route('alerts.index') }}" class="text-indigo-600 hover:text-indigo-900">View all</a>
            @if ($canAct && auth()->user()->canManageAlerts())
                <a href="{{ route('reorder-rules.index') }}" class="text-gray-600 hover:text-gray-900">Rules</a>
            @endif
        </div>
    </div>

    <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-gray-200 text-sm">
            <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                <tr>
                    <th class="px-4 py-3">Product</th>
                    <th class="px-4 py-3">Warehouse</th>
                    <th class="px-4 py-3 text-right">Available</th>
                    <th class="px-4 py-3 text-right">Min Level</th>
                    <th class="px-4 py-3">Triggered</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($widget['items'] as $alert)
                    <tr>
                        <td class="px-4 py-3 font-medium text-gray-900">
                            {{ $alert->product->sku }} &ndash; {{ $alert->product->name }}
                        </td>
                        <td class="px-4 py-3">{{ $alert->warehouse->name }}</td>
                        <td class="px-4 py-3 text-right font-semibold text-red-600">{{ $alert->current_stock }}</td>
                        <td class="px-4 py-3 text-right">{{ $alert->min_level }}</td>
                        <td class="px-4 py-3 whitespace-nowrap text-gray-500">{{ $alert->triggered_at->format('d M Y') }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="px-4 py-6 text-center text-gray-500">No active low-stock alerts.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
