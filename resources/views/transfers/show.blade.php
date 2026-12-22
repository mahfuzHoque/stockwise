
<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <h2 class="font-semibold text-xl text-gray-800">
                Transfer Details
            </h2>

            <a href="{{ route('transfers.index') }}"
               class="px-4 py-2 bg-gray-200 rounded-md">
                Back to Transfers
            </a>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">

            @if (session('success'))
                <div class="mb-4 p-4 bg-green-100 text-green-800 rounded-md">
                    {{ session('success') }}
                </div>
            @endif

            @if ($errors->any())
                <div class="mb-4 p-4 bg-red-100 text-red-800 rounded-md">
                    <ul class="list-disc list-inside">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @php
                $statusColors = [
                    'draft' => 'bg-gray-100 text-gray-800',
                    'dispatched' => 'bg-blue-100 text-blue-800',
                    'in_transit' => 'bg-blue-100 text-blue-800',
                    'partially_received' => 'bg-yellow-100 text-yellow-800',
                    'received' => 'bg-green-100 text-green-800',
                    'cancelled' => 'bg-red-100 text-red-800',
                ];
            @endphp

            <div class="bg-white p-6 shadow-sm rounded-lg mb-6">
                <div class="flex flex-wrap justify-between gap-4">
                    <div>
                        <p class="text-sm text-gray-500">Transfer Number</p>
                        <h3 class="text-xl font-bold">
                            {{ $transfer->transfer_number }}
                        </h3>
                    </div>

                    <div>
                        <span class="px-3 py-2 rounded-full text-sm font-semibold {{ $statusColors[$transfer->status] ?? 'bg-gray-100' }}">
                            {{ ucwords(str_replace('_', ' ', $transfer->status)) }}
                        </span>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mt-6">
                    <div>
                        <p class="text-sm text-gray-500">Source Warehouse</p>
                        <p class="font-semibold">
                            {{ $transfer->sourceWarehouse->name }}
                            ({{ $transfer->sourceWarehouse->code }})
                        </p>
                    </div>

                    <div>
                        <p class="text-sm text-gray-500">Destination Warehouse</p>
                        <p class="font-semibold">
                            {{ $transfer->destinationWarehouse->name }}
                            ({{ $transfer->destinationWarehouse->code }})
                        </p>
                    </div>

                    <div>
                        <p class="text-sm text-gray-500">Created By</p>
                        <p class="font-semibold">
                            {{ $transfer->creator->name ?? 'Unknown' }}
                        </p>
                    </div>

                    <div>
                        <p class="text-sm text-gray-500">Created At</p>
                        <p class="font-semibold">
                            {{ $transfer->created_at->format('d M Y, h:i A') }}
                        </p>
                    </div>

                    @if ($transfer->dispatched_at)
                        <div>
                            <p class="text-sm text-gray-500">Dispatched At</p>
                            <p class="font-semibold">
                                {{ $transfer->dispatched_at->format('d M Y, h:i A') }}
                            </p>
                        </div>
                    @endif

                    @if ($transfer->received_at)
                        <div>
                            <p class="text-sm text-gray-500">Received At</p>
                            <p class="font-semibold">
                                {{ $transfer->received_at->format('d M Y, h:i A') }}
                            </p>
                        </div>
                    @endif
                </div>

                @if ($transfer->notes)
                    <div class="mt-6 border-t pt-4">
                        <p class="text-sm text-gray-500">Notes</p>
                        <p>{{ $transfer->notes }}</p>
                    </div>
                @endif
            </div>

            <div class="bg-white shadow-sm rounded-lg overflow-hidden mb-6">
                <div class="p-6">
                    <h3 class="text-lg font-semibold">Transfer Products</h3>
                </div>

                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-4 py-3 text-left text-xs uppercase">SKU</th>
                                <th class="px-4 py-3 text-left text-xs uppercase">Product</th>
                                <th class="px-4 py-3 text-right text-xs uppercase">Requested</th>
                                <th class="px-4 py-3 text-right text-xs uppercase">Dispatched</th>
                                <th class="px-4 py-3 text-right text-xs uppercase">Received</th>
                                <th class="px-4 py-3 text-right text-xs uppercase">Accepted</th>
                                <th class="px-4 py-3 text-left text-xs uppercase">Receipt status</th>
                                @if ($transfer->status === 'draft')
                                    <th class="px-4 py-3 text-right text-xs uppercase">Available at Source</th>
                                @endif
                            </tr>
                        </thead>

                        <tbody class="divide-y divide-gray-200">
                            @foreach ($transfer->items as $item)
                                @php
                                    $balance = $sourceBalances->get($item->product_id);
                                    $available = $balance
                                        ? $balance->availableQuantity()
                                        : 0;
                                    $outstanding = $item->outstandingQuantity();
                                    $rejected = $item->rejectedQuantity();
                                @endphp

                                <tr>
                                    <td class="px-4 py-4 text-sm">
                                        {{ $item->product->sku }}
                                    </td>

                                    <td class="px-4 py-4 text-sm">
                                        {{ $item->product->name }}
                                    </td>

                                    <td class="px-4 py-4 text-sm text-right">
                                        {{ number_format((float) $item->requested_quantity, 4) }}
                                    </td>

                                    <td class="px-4 py-4 text-sm text-right">
                                        {{ number_format((float) $item->dispatched_quantity, 4) }}
                                    </td>

                                    <td class="px-4 py-4 text-sm text-right">
                                        {{ number_format((float) $item->received_quantity, 4) }}
                                    </td>

                                    <td class="px-4 py-4 text-sm text-right">
                                        {{ number_format((float) $item->accepted_quantity, 4) }}
                                    </td>

                                    <td class="px-4 py-4 text-sm">
                                        @if (in_array($transfer->status, ['draft', 'cancelled'], true))
                                            <span class="text-gray-500">—</span>
                                        @elseif (in_array($transfer->status, ['dispatched', 'in_transit'], true))
                                            <span class="text-gray-500">Awaiting receipt</span>
                                        @elseif ($outstanding < 0 || $rejected < 0)
                                            <span class="font-semibold text-red-700">Check quantities</span>
                                        @elseif ($outstanding == 0 && $rejected == 0)
                                            <span class="font-medium text-green-700">Fully accepted</span>
                                        @else
                                            @if ($outstanding > 0)
                                                <p class="font-semibold text-yellow-800">{{ $outstanding }} outstanding</p>
                                            @endif
                                            @if ($rejected > 0)
                                                <p class="font-semibold text-red-700">{{ $rejected }} rejected</p>
                                            @endif
                                        @endif

                                        @if (filled($item->notes))
                                            <p class="mt-1 max-w-xs whitespace-pre-line break-words text-xs text-gray-600">{{ $item->notes }}</p>
                                        @endif
                                    </td>

                                    @if ($transfer->status === 'draft')
                                        <td class="px-4 py-4 text-sm text-right">
                                            {{ number_format($available, 4) }}
                                        </td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            @if ($transfer->status === 'draft' && auth()->user()->canManageLedger())
                <div class="bg-white p-6 shadow-sm rounded-lg">
                    <h3 class="text-lg font-semibold mb-3">Dispatch Transfer</h3>

                    <p class="text-sm text-gray-500 mb-4">
                        Dispatching deducts the requested quantities from the source warehouse.
                        Available stock is checked before the operation.
                    </p>

                    <div class="flex flex-wrap gap-3">
                        <form method="POST"
                              action="{{ route('transfers.dispatch', $transfer) }}"
                              onsubmit="return confirm('Dispatch this transfer and deduct source stock?')">
                            @csrf
                            @method('PATCH')

                            <button type="submit"
                                    class="px-5 py-2 bg-indigo-600 text-white rounded-md hover:bg-indigo-700">
                                Dispatch Transfer
                            </button>
                        </form>

                        <form method="POST"
                              action="{{ route('transfers.cancel', $transfer) }}"
                              onsubmit="return confirm('Cancel this draft transfer?')">
                            @csrf
                            @method('PATCH')

                            <button type="submit"
                                    class="px-5 py-2 bg-red-600 text-white rounded-md hover:bg-red-700">
                                Cancel Transfer
                            </button>
                        </form>
                    </div>
                </div>
            @endif

            @if (in_array($transfer->status, ['in_transit', 'partially_received'], true) && auth()->user()->canManageLedger())
                <div class="bg-white p-6 shadow-sm rounded-lg">
                    <h3 class="text-lg font-semibold mb-2">Receive Transfer</h3>

                    <p class="text-sm text-gray-500 mb-5">
                        Enter the additional quantity physically received and the quantity accepted.
                        Damaged or missing quantities should not be included as accepted stock.
                    </p>

                    <form method="POST"
                          action="{{ route('transfers.receive', $transfer) }}">
                        @csrf
                        @method('PATCH')

                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-gray-200">
                                <thead class="bg-gray-50">
                                    <tr>
                                        <th class="px-4 py-3 text-left text-xs uppercase">Product</th>
                                        <th class="px-4 py-3 text-right text-xs uppercase">Remaining</th>
                                        <th class="px-4 py-3 text-left text-xs uppercase">Received Now</th>
                                        <th class="px-4 py-3 text-left text-xs uppercase">Accepted Now</th>
                                        <th class="px-4 py-3 text-left text-xs uppercase">Discrepancy Notes</th>
                                    </tr>
                                </thead>

                                <tbody class="divide-y divide-gray-200">
                                    @foreach ($transfer->items as $index => $item)
                                        @php
                                            $remaining = $item->outstandingQuantity();
                                        @endphp

                                        <tr>
                                            <td class="px-4 py-4 text-sm">
                                                <input type="hidden"
                                                       name="items[{{ $index }}][transfer_item_id]"
                                                       value="{{ $item->id }}">

                                                <p class="font-medium">{{ $item->product->name }}</p>
                                                <p class="text-gray-500">{{ $item->product->sku }}</p>
                                            </td>

                                            <td class="px-4 py-4 text-sm text-right">
                                                {{ number_format($remaining, 4) }}
                                            </td>

                                            <td class="px-4 py-4">
                                                <input type="number"
                                                       name="items[{{ $index }}][received_quantity]"
                                                       min="0"
                                                       max="{{ number_format($remaining, 4, '.', '') }}"
                                                       step="1"
                                                       value="0"
                                                       required
                                                       class="w-32 rounded-md border-gray-300">
                                            </td>

                                            <td class="px-4 py-4">
                                                <input type="number"
                                                       name="items[{{ $index }}][accepted_quantity]"
                                                       min="0"
                                                       max="{{ number_format($remaining, 4, '.', '') }}"
                                                       step="1"
                                                       value="0"
                                                       required
                                                       class="w-32 rounded-md border-gray-300">
                                            </td>

                                            <td class="px-4 py-4">
                                                <input type="text"
                                                       name="items[{{ $index }}][notes]"
                                                       maxlength="1000"
                                                       placeholder="Optional"
                                                       class="w-48 rounded-md border-gray-300">
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>

                        <div class="mt-5">
                            <button type="submit"
        style="display:inline-block; background-color:#15803d; color:white; padding:10px 20px; border:0; border-radius:6px; cursor:pointer; font-weight:600;">
    Record Receipt
</button>
                        </div>
                    </form>
                </div>
            @endif

            @if (in_array($transfer->status, ['received', 'cancelled'], true))
                <div class="bg-white p-6 shadow-sm rounded-lg">
                    <p class="font-semibold">
                        {{ $transfer->status === 'received'
                            ? 'All dispatched units have been accounted for. Only accepted units were added to destination stock.'
                            : 'This transfer has been cancelled.' }}
                    </p>
                </div>
            @endif

        </div>
    </div>
</x-app-layout>
