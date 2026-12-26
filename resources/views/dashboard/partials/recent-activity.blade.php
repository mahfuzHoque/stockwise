<div class="bg-white shadow-sm sm:rounded-lg overflow-hidden">
    <div class="flex items-center justify-between border-b border-gray-100 px-6 py-4">
        <div>
            <h3 class="text-base font-semibold text-gray-900">Recent Warehouse Activity</h3>
            <p class="text-xs text-gray-500">Latest stock ledger movements across warehouses</p>
        </div>
        @if (auth()->user()->canViewStockAvailability())
            <a href="{{ route('stock-availability.index') }}" class="text-sm text-indigo-600 hover:text-indigo-900">Stock availability</a>
        @endif
    </div>

    <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-gray-200 text-sm">
            <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                <tr>
                    <th class="px-4 py-3">Date</th>
                    <th class="px-4 py-3">Type</th>
                    <th class="px-4 py-3">Product</th>
                    <th class="px-4 py-3">Warehouse</th>
                    <th class="px-4 py-3 text-right">Quantity</th>
                    <th class="px-4 py-3">User</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($widget['items'] as $entry)
                    <tr>
                        <td class="px-4 py-3 whitespace-nowrap text-gray-600">
                            {{ $entry->created_at?->format('d M Y, H:i') ?? '—' }}
                        </td>
                        <td class="px-4 py-3">
                            <span class="inline-flex rounded-full px-2 py-0.5 text-xs font-semibold {{ $entry->quantity > 0 ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800' }}">
                                {{ ucfirst(str_replace('_', ' ', $entry->type)) }}
                            </span>
                        </td>
                        <td class="px-4 py-3 font-medium text-gray-900">
                            {{ $entry->product?->sku ?? '—' }} &ndash; {{ $entry->product?->name ?? '—' }}
                        </td>
                        <td class="px-4 py-3">{{ $entry->warehouse?->name ?? '—' }}</td>
                        <td class="px-4 py-3 text-right font-semibold {{ $entry->quantity > 0 ? 'text-green-700' : 'text-red-600' }}">
                            {{ $entry->quantity > 0 ? '+' . $entry->quantity : $entry->quantity }}
                        </td>
                        <td class="px-4 py-3 text-gray-600">{{ $entry->user?->name ?? '—' }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="px-4 py-6 text-center text-gray-500">No warehouse activity recorded yet.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
