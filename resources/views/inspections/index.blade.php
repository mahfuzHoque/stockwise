<x-app-layout>
    <x-slot name="header">
        <h2 class="text-xl font-semibold text-gray-800">Quality inspections</h2>
    </x-slot>
    <div class="mx-auto max-w-7xl space-y-5 px-4 py-8 text-sm sm:px-6 lg:px-8">
        <x-flash-status />
        @if ($errors->any())
            <ul role="alert" class="list-inside list-disc rounded-md bg-red-50 p-4 text-red-800">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        @endif

        <h3 class="text-lg font-semibold">Quarantined units awaiting a decision</h3>
        <div class="divide-y rounded-lg bg-white shadow-sm">
            @forelse ($pending as $inspection)
                <div class="flex flex-wrap items-start justify-between gap-4 p-5">
                    <div>
                        <p class="font-semibold">{{ $inspection->quarantined_quantity }} {{ $inspection->orderItem->product->unit_of_measure }} · {{ $inspection->orderItem->product->name }} ({{ $inspection->orderItem->product->sku }})</p>
                        <p class="text-gray-600">PO-{{ $inspection->receiving->purchase_order_id }} · {{ $inspection->receiving->purchaseOrder->supplier->name }} · {{ $inspection->receiving->purchaseOrder->warehouse->name }} · Delivery {{ $inspection->receiving->delivery_reference }}</p>
                        <p class="mt-1 break-words">Reason: {{ $inspection->reason }}</p>
                    </div>
                    @if (auth()->user()->canManageLedger())
                        <form method="POST" action="{{ route('inspections.resolve', $inspection) }}" class="flex flex-wrap items-end gap-3">
                            @csrf
                            @method('PATCH')
                            <div>
                                <x-input-label for="release_{{ $inspection->id }}" value="Release to stock" />
                                <x-text-input id="release_{{ $inspection->id }}" name="release_quantity" type="number" min="0" step="1" :max="$inspection->quarantined_quantity" class="mt-1 w-28 text-sm" required />
                            </div>
                            <div>
                                <x-input-label for="note_{{ $inspection->id }}" value="Decision note" />
                                <x-text-input id="note_{{ $inspection->id }}" name="resolution_note" maxlength="1000" class="mt-1 w-56 text-sm" required />
                            </div>
                            <x-primary-button>Save decision</x-primary-button>
                            <p class="w-full text-gray-600">Units you do not release are rejected. This can be done once.</p>
                        </form>
                    @endif
                </div>
            @empty
                <p class="p-6 text-gray-600">Nothing is in quarantine.</p>
            @endforelse
        </div>

        <h3 class="text-lg font-semibold">Inspection history</h3>
        <div class="overflow-x-auto rounded-lg bg-white shadow-sm">
            <table class="w-full text-right tabular-nums">
                <thead class="bg-gray-50 text-xs uppercase text-gray-600">
                    <tr>
                        <th class="p-3 text-left">Delivery</th>
                        <th class="p-3 text-left">Product</th>
                        <th class="p-3">Accepted</th>
                        <th class="p-3">Rejected</th>
                        <th class="p-3">Quarantined</th>
                        <th class="p-3 text-left">Quarantine decision</th>
                        <th class="p-3 text-left">Inspected by</th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                    @forelse ($inspections as $inspection)
                        <tr>
                            <td class="p-3 text-left">PO-{{ $inspection->receiving->purchase_order_id }} · {{ $inspection->receiving->delivery_reference }}</td>
                            <td class="p-3 text-left">{{ $inspection->orderItem->product->sku }}</td>
                            <td class="p-3">{{ $inspection->accepted_quantity }}</td>
                            <td class="p-3">{{ $inspection->rejected_quantity }}</td>
                            <td class="p-3">{{ $inspection->quarantined_quantity }}</td>
                            <td class="p-3 text-left">
                                @if ($inspection->resolved_at)
                                    {{ $inspection->released_quantity }} released, {{ $inspection->quarantined_quantity - $inspection->released_quantity }} rejected by {{ $inspection->resolver->name }}
                                @elseif ($inspection->heldQuantity() > 0)
                                    Waiting
                                @else
                                    —
                                @endif
                            </td>
                            <td class="p-3 text-left">{{ $inspection->inspector->name }} · {{ $inspection->created_at->format('d M Y') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="p-6 text-center text-gray-600">No inspections recorded yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $inspections->links() }}
    </div>
</x-app-layout>
