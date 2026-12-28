<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            {{ __('Check Batches Before Issuing') }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-4xl mx-auto sm:px-6 lg:px-8 space-y-6">
            <div class="bg-white shadow sm:rounded-lg p-6 text-sm text-gray-700 space-y-1">
                <p><span class="font-medium">Product:</span> {{ $product->sku }} - {{ $product->name }}</p>
                <p><span class="font-medium">Warehouse:</span> {{ $warehouse->name }}</p>
                <p><span class="font-medium">Storage location:</span> {{ $location?->label() ?? 'Unassigned' }}</p>
                <p><span class="font-medium">Quantity to issue:</span> {{ $quantity }} {{ $product->unit_of_measure }}</p>
                <p>
                    <span class="font-medium">Method:</span>
                    {{ $product->allocation_method === 'fefo' ? 'FEFO (earliest expiry first)' : 'FIFO (oldest received first)' }}
                </p>
                @if ($notes)
                    <p><span class="font-medium">Notes:</span> {{ $notes }}</p>
                @endif
            </div>

            <div class="bg-white shadow sm:rounded-lg overflow-x-auto">
                <table class="min-w-full text-sm text-left">
                    <thead class="bg-gray-50 text-gray-600">
                        <tr>
                            <th class="px-4 py-3">Order</th>
                            <th class="px-4 py-3">Lot number</th>
                            <th class="px-4 py-3">Received</th>
                            <th class="px-4 py-3">Expiry</th>
                            <th class="px-4 py-3">Remaining now</th>
                            <th class="px-4 py-3">To issue</th>
                            <th class="px-4 py-3">Left after</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200">
                        @foreach ($picks as $pick)
                            <tr>
                                <td class="px-4 py-3">{{ $loop->iteration }}</td>
                                <td class="px-4 py-3 font-medium">{{ $pick['batch']->lot_number }}</td>
                                <td class="px-4 py-3">{{ $pick['batch']->received_date->format('Y-m-d') }}</td>
                                <td class="px-4 py-3">{{ $pick['batch']->expiry_date?->format('Y-m-d') ?? 'None' }}</td>
                                <td class="px-4 py-3">{{ (float) $pick['batch']->quantity_remaining }}</td>
                                <td class="px-4 py-3 font-medium">{{ $pick['quantity'] }}</td>
                                <td class="px-4 py-3">{{ round((float) $pick['batch']->quantity_remaining - $pick['quantity'], 4) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <form method="POST" action="{{ route('allocations.store') }}" class="flex items-center gap-4">
                @csrf
                <input type="hidden" name="product_id" value="{{ $product->id }}">
                <input type="hidden" name="warehouse_id" value="{{ $warehouse->id }}">
                <input type="hidden" name="location_id" value="{{ $location?->id }}">
                <input type="hidden" name="quantity" value="{{ $quantity }}">
                <input type="hidden" name="notes" value="{{ $notes }}">
                <input type="hidden" name="code" value="{{ $code }}">

                <x-primary-button>Confirm and issue</x-primary-button>
                <a href="{{ route('allocations.create') }}" class="text-sm text-gray-600 underline">Start again</a>
            </form>
        </div>
    </div>
</x-app-layout>