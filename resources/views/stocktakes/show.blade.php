<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            Count #{{ $stocktake->id }} ({{ ucfirst($stocktake->status) }})
        </h2>
    </x-slot>

    @php
        $canCount = $stocktake->isOpen() && auth()->user()->hasRole('admin', 'warehouse_staff');
    @endphp

    <div class="py-12">
        <div class="max-w-6xl mx-auto sm:px-6 lg:px-8 space-y-6">

            <x-flash-status />

            @if ($errors->any())
                <div class="rounded-md bg-red-50 border border-red-200 p-4 text-sm text-red-800" role="alert">
                    @foreach (array_unique($errors->all()) as $message)
                        <p>{{ $message }}</p>
                    @endforeach
                </div>
            @endif

            <div class="bg-white shadow sm:rounded-lg p-6 text-sm text-gray-700 space-y-1">
                <p><span class="font-medium">Warehouse:</span> {{ $stocktake->warehouse->name }}</p>
                <p><span class="font-medium">Location:</span> {{ $stocktake->location?->label() ?? 'Whole warehouse' }}</p>
                <p><span class="font-medium">Started:</span> {{ $stocktake->created_at->format('Y-m-d H:i') }} by {{ $stocktake->starter->name }}</p>
                @if ($stocktake->completed_at)
                    <p><span class="font-medium">Completed:</span> {{ $stocktake->completed_at->format('Y-m-d H:i') }} by {{ $stocktake->completer->name }}</p>
                @endif
                @if ($stocktake->notes)
                    <p><span class="font-medium">Notes:</span> {{ $stocktake->notes }}</p>
                @endif
            </div>

            <form method="POST" action="{{ route('stocktakes.update', $stocktake) }}" class="space-y-6">
                @csrf
                @method('PUT')

                <div class="bg-white shadow sm:rounded-lg overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50 text-left text-xs font-medium text-gray-500 uppercase">
                            <tr>
                                <th class="px-4 py-3">Product</th>
                                <th class="px-4 py-3">Batch</th>
                                <th class="px-4 py-3 text-right">System (frozen)</th>
                                <th class="px-4 py-3 text-right">Counted</th>
                                <th class="px-4 py-3 text-right">Difference</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach ($lines as $line)
                                <tr>
                                    <td class="px-4 py-3">{{ $line->product->sku }} - {{ $line->product->name }}</td>
                                    <td class="px-4 py-3">
                                        {{ $line->batch?->lot_number ?? ($stocktake->location_id ? 'All batches' : 'No batch') }}
                                        @if ((float) $line->system_quantity < 0)
                                            <p class="text-xs text-amber-700">The batches hold more than the stock ledger. Enter 0 here if nothing is outside a batch.</p>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-right">{{ (float) $line->system_quantity }}</td>
                                    <td class="px-4 py-3 text-right">
                                        @if ($canCount)
                                            <input type="number" step="1" min="0" name="counts[{{ $line->id }}]"
                                                   value="{{ old('counts.'.$line->id, $line->isCounted() ? (float) $line->counted_quantity : '') }}"
                                                   aria-label="Counted quantity for {{ $line->product->sku }} {{ $line->batch?->lot_number }}"
                                                   class="w-28 border-gray-300 rounded-md shadow-sm text-right">
                                        @else
                                            {{ $line->isCounted() ? (float) $line->counted_quantity : '-' }}
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-right font-medium">
                                        @if (! $line->isCounted())
                                            <span class="text-gray-400">Not counted</span>
                                        @elseif ($line->variance() < 0)
                                            <span class="text-red-700">{{ $line->variance() }}</span>
                                        @elseif ($line->variance() > 0)
                                            <span class="text-amber-700">+{{ $line->variance() }}</span>
                                        @else
                                            <span class="text-green-700">0</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                                <div class="flex items-center gap-4">
                    @if ($canCount)
                        <x-primary-button name="action" value="save">Save counts</x-primary-button>
                        <x-primary-button name="action" value="complete"
                                          onclick="return confirm('Complete this count? You cannot change it afterwards.')">
                            Save and complete
                        </x-primary-button>
                    @endif
                    @if (! $stocktake->isOpen())
                        @php
                            $latest = $stocktake->adjustments->sortBy('id')->last();
                        @endphp
                        @if ($latest && $latest->status !== 'rejected')
                            <a href="{{ route('adjustments.show', $latest) }}" class="text-sm text-indigo-600 underline">View adjustment #{{ $latest->id }}</a>
                        @elseif (auth()->user()->hasRole('admin', 'warehouse_staff') && $lines->contains(fn ($line) => $line->variance() !== 0.0))
                            <a href="{{ route('adjustments.create', $stocktake) }}" class="text-sm text-indigo-600 underline">Resolve differences</a>
                        @endif
                    @endif
                    <a href="{{ route('stocktakes.index') }}" class="text-sm text-gray-600 underline">Back to list</a>
                </div>
            </form>
        </div>
    </div>
</x-app-layout>