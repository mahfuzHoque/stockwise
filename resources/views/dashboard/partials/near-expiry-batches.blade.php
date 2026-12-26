<div class="bg-white shadow-sm sm:rounded-lg overflow-hidden">
    <div class="flex items-center justify-between border-b border-gray-100 px-6 py-4">
        <div>
            <h3 class="text-base font-semibold text-gray-900">Near-Expiry Batches</h3>
            <p class="text-xs text-gray-500">Batches approaching expiry or already expired</p>
        </div>
        @if (Route::has('batches.index') && auth()->user()->hasRole('admin', 'warehouse_staff', 'procurement_officer', 'approver', 'auditor'))
            <a href="{{ route('batches.index') }}" class="text-sm text-indigo-600 hover:text-indigo-900">View batches</a>
        @endif
    </div>

    @if (! $widget['available'])
        <div class="p-6 text-sm text-gray-500">
            {{ $widget['reason'] }}
        </div>
    @else
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                    <tr>
                        <th class="px-4 py-3">Lot</th>
                        <th class="px-4 py-3">Product</th>
                        <th class="px-4 py-3">Warehouse</th>
                        <th class="px-4 py-3">Expiry</th>
                        <th class="px-4 py-3">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($widget['items'] as $batch)
                        @php($effectiveStatus = $batch->computeStatus())
                        <tr>
                            <td class="px-4 py-3 font-medium text-gray-900">{{ $batch->lot_number }}</td>
                            <td class="px-4 py-3">{{ $batch->product->sku }} &ndash; {{ $batch->product->name }}</td>
                            <td class="px-4 py-3">{{ $batch->warehouse->name }}</td>
                            <td class="px-4 py-3 whitespace-nowrap">{{ $batch->expiry_date?->format('d M Y') ?? '—' }}</td>
                            <td class="px-4 py-3">
                                <span class="inline-flex rounded-full px-2 py-0.5 text-xs font-semibold {{ $effectiveStatus === 'expired' ? 'bg-red-100 text-red-800' : 'bg-yellow-100 text-yellow-800' }}">
                                    {{ ucfirst(str_replace('_', ' ', $effectiveStatus)) }}
                                </span>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-4 py-6 text-center text-gray-500">No near-expiry or expired batches.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @endif
</div>
