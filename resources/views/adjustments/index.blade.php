<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            {{ __('Stock Adjustments') }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">

            <x-flash-status />

            <div class="bg-white shadow sm:rounded-lg overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50 text-left text-xs font-medium text-gray-500 uppercase">
                        <tr>
                            <th class="px-4 py-3">Adjustment</th>
                            <th class="px-4 py-3">Count</th>
                            <th class="px-4 py-3">Warehouse</th>
                            <th class="px-4 py-3">Submitted by</th>
                            <th class="px-4 py-3 text-right">Differences</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3">Decided by</th>
                            <th class="px-4 py-3"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($adjustments as $adjustment)
                            @php
                                $badge = match ($adjustment->status) {
                                    'approved' => 'bg-green-100 text-green-800',
                                    'rejected' => 'bg-red-100 text-red-800',
                                    default => 'bg-yellow-100 text-yellow-800',
                                };
                            @endphp
                            <tr>
                                <td class="px-4 py-3 font-medium">#{{ $adjustment->id }}</td>
                                <td class="px-4 py-3">#{{ $adjustment->stocktake_id }}</td>
                                <td class="px-4 py-3">{{ $adjustment->stocktake->warehouse->name }}</td>
                                <td class="px-4 py-3">{{ $adjustment->submitter->name }}</td>
                                <td class="px-4 py-3 text-right">{{ $adjustment->lines_count }}</td>
                                <td class="px-4 py-3">
                                    <span class="px-2 py-1 rounded-full text-xs font-medium {{ $badge }}">{{ ucfirst($adjustment->status) }}</span>
                                </td>
                                <td class="px-4 py-3">{{ $adjustment->decider?->name ?? '-' }}</td>
                                <td class="px-4 py-3 text-right">
                                    <a href="{{ route('adjustments.show', $adjustment) }}" class="text-indigo-600 hover:underline">Open</a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="px-4 py-6 text-center text-gray-500">No adjustments yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            {{ $adjustments->links() }}
        </div>
    </div>
</x-app-layout>