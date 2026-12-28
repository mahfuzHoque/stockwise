<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            Adjustment #{{ $adjustment->id }} ({{ ucfirst($adjustment->status) }})
        </h2>
    </x-slot>

    @php
        $canDecide = $adjustment->isPending()
            && auth()->user()->hasRole('admin', 'approver')
            && auth()->id() !== (int) $adjustment->submitted_by;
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
                <p>
                    <span class="font-medium">From:</span>
                    <a href="{{ route('stocktakes.show', $adjustment->stocktake) }}" class="text-indigo-600 hover:underline">Count #{{ $adjustment->stocktake_id }}</a>
                </p>
                <p><span class="font-medium">Warehouse:</span> {{ $adjustment->stocktake->warehouse->name }}</p>
                <p><span class="font-medium">Location:</span> {{ $adjustment->stocktake->location?->label() ?? 'Whole warehouse' }}</p>
                <p><span class="font-medium">Submitted:</span> {{ $adjustment->created_at->format('Y-m-d H:i') }} by {{ $adjustment->submitter->name }}</p>
                @if ($adjustment->decided_at)
                    <p><span class="font-medium">{{ ucfirst($adjustment->status) }}:</span> {{ $adjustment->decided_at->format('Y-m-d H:i') }} by {{ $adjustment->decider->name }}</p>
                @endif
                @if ($adjustment->decision_note)
                    <p><span class="font-medium">Note:</span> {{ $adjustment->decision_note }}</p>
                @endif
            </div>

            <div class="bg-white shadow sm:rounded-lg overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50 text-left text-xs font-medium text-gray-500 uppercase">
                        <tr>
                            <th class="px-4 py-3">Product</th>
                            <th class="px-4 py-3">Batch</th>
                            <th class="px-4 py-3 text-right">Change</th>
                            <th class="px-4 py-3">Reason</th>
                            <th class="px-4 py-3">Ledger entry</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach ($adjustment->lines as $line)
                            <tr>
                                <td class="px-4 py-3">{{ $line->stocktakeLine->product->sku }} - {{ $line->stocktakeLine->product->name }}</td>
                                <td class="px-4 py-3">{{ $line->stocktakeLine->batch?->lot_number ?? ($adjustment->stocktake->location_id ? 'All batches' : 'No batch') }}</td>
                                <td class="px-4 py-3 text-right font-medium">{{ (float) $line->quantity > 0 ? '+' : '' }}{{ (float) $line->quantity }}</td>
                                <td class="px-4 py-3">{{ $line->reason }}</td>
                                <td class="px-4 py-3">
                                    @if ($line->stock_ledger_id)
                                        <a href="{{ route('ledger.show', $line->stock_ledger_id) }}" class="text-indigo-600 hover:underline">#{{ $line->stock_ledger_id }}</a>
                                    @else
                                        -
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($canDecide)
                <form method="POST" action="{{ route('adjustments.approve', $adjustment) }}" class="bg-white shadow sm:rounded-lg p-6 space-y-4">
                    @csrf
                    @method('PATCH')

                    <div>
                        <x-input-label for="note" value="Note (needed if you reject)" />
                        <textarea id="note" name="note" rows="3" maxlength="1000" class="block mt-1 w-full border-gray-300 rounded-md shadow-sm">{{ old('note') }}</textarea>
                    </div>

                    <div class="flex items-center gap-4">
                        <x-primary-button>Approve and correct stock</x-primary-button>
                        <button type="submit" formaction="{{ route('adjustments.reject', $adjustment) }}" class="text-sm text-red-600 hover:underline">
                            Reject
                        </button>
                    </div>
                </form>
            @elseif ($adjustment->isPending())
                <p class="text-sm text-gray-600">Waiting for an approver. The person who submitted this cannot approve it.</p>
            @endif

            <a href="{{ route('adjustments.index') }}" class="inline-block text-sm text-gray-600 underline">Back to list</a>
        </div>
    </div>
</x-app-layout>