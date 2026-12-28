<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">
                {{ __('Stocktakes') }}
            </h2>
            @if (auth()->user()->hasRole('admin', 'warehouse_staff'))
                <a href="{{ route('stocktakes.create') }}"
                   class="inline-flex items-center px-4 py-2 bg-gray-800 text-white text-xs font-semibold uppercase tracking-widest rounded-md hover:bg-gray-700">
                    Start a count
                </a>
            @endif
        </div>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">

            <x-flash-status />
            
            <a href="{{ route('adjustments.index') }}" class="inline-block text-sm text-indigo-600 underline">View stock adjustments</a>

            <div class="bg-white shadow sm:rounded-lg overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50 text-left text-xs font-medium text-gray-500 uppercase">
                        <tr>
                            <th class="px-4 py-3">Count</th>
                            <th class="px-4 py-3">Warehouse</th>
                            <th class="px-4 py-3">Location</th>
                            <th class="px-4 py-3">Started by</th>
                            <th class="px-4 py-3">Started</th>
                            <th class="px-4 py-3 text-right">Lines</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($stocktakes as $stocktake)
                            <tr>
                                <td class="px-4 py-3 font-medium">#{{ $stocktake->id }}</td>
                                <td class="px-4 py-3">{{ $stocktake->warehouse->name }}</td>
                                <td class="px-4 py-3">{{ $stocktake->location?->label() ?? 'Whole warehouse' }}</td>
                                <td class="px-4 py-3">{{ $stocktake->starter->name }}</td>
                                <td class="px-4 py-3 whitespace-nowrap">{{ $stocktake->created_at->format('Y-m-d H:i') }}</td>
                                <td class="px-4 py-3 text-right">{{ $stocktake->lines_count }}</td>
                                <td class="px-4 py-3">
                                    <span class="px-2 py-1 rounded-full text-xs font-medium {{ $stocktake->isOpen() ? 'bg-yellow-100 text-yellow-800' : 'bg-green-100 text-green-800' }}">
                                        {{ ucfirst($stocktake->status) }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <a href="{{ route('stocktakes.show', $stocktake) }}" class="text-indigo-600 hover:underline">Open</a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="px-4 py-6 text-center text-gray-500">No counts yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            {{ $stocktakes->links() }}
        </div>
    </div>
</x-app-layout>