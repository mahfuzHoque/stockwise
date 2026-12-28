<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            Resolve Differences: Count #{{ $stocktake->id }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-6xl mx-auto sm:px-6 lg:px-8 space-y-6">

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
                <p>Find out why each number is different and write it down. Stock changes only after someone else approves.</p>
            </div>

            @if ($differences->isEmpty())
                <div class="bg-white shadow sm:rounded-lg p-6 text-sm text-gray-700">
                    This count matched the system, so there is nothing to adjust.
                </div>
            @else
                <form method="POST" action="{{ route('adjustments.store', $stocktake) }}" class="space-y-6">
                    @csrf

                    <div class="bg-white shadow sm:rounded-lg overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200 text-sm">
                            <thead class="bg-gray-50 text-left text-xs font-medium text-gray-500 uppercase">
                                <tr>
                                    <th class="px-4 py-3">Product</th>
                                    <th class="px-4 py-3">Batch</th>
                                    <th class="px-4 py-3 text-right">System</th>
                                    <th class="px-4 py-3 text-right">Counted</th>
                                    <th class="px-4 py-3 text-right">Difference</th>
                                    <th class="px-4 py-3">Reason</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                @foreach ($differences as $line)
                                    <tr>
                                        <td class="px-4 py-3">{{ $line->product->sku }} - {{ $line->product->name }}</td>
                                        <td class="px-4 py-3">{{ $line->batch?->lot_number ?? ($stocktake->location_id ? 'All batches' : 'No batch') }}</td>
                                        <td class="px-4 py-3 text-right">{{ (float) $line->system_quantity }}</td>
                                        <td class="px-4 py-3 text-right">{{ (float) $line->counted_quantity }}</td>
                                        <td class="px-4 py-3 text-right font-medium">{{ $line->variance() > 0 ? '+' : '' }}{{ $line->variance() }}</td>
                                        <td class="px-4 py-3">
                                            <input type="text" name="reasons[{{ $line->id }}]" maxlength="500" required
                                                   value="{{ old('reasons.'.$line->id) }}"
                                                   placeholder="For example: damaged, lost, miscounted"
                                                   aria-label="Reason for {{ $line->product->sku }} {{ $line->batch?->lot_number }}"
                                                   class="w-full border-gray-300 rounded-md shadow-sm text-sm">
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    <x-primary-button>Send for approval</x-primary-button>
                </form>
            @endif

            <a href="{{ route('stocktakes.show', $stocktake) }}" class="inline-block text-sm text-gray-600 underline">Back to count</a>
        </div>
    </div>
</x-app-layout>