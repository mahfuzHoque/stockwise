<x-app-layout>
    <x-slot name="header">
        <h2 class="text-xl font-semibold text-gray-800">Receive delivery · PO-{{ $order->id }}</h2>
    </x-slot>
    <div class="mx-auto max-w-7xl space-y-5 px-4 py-8 text-sm sm:px-6">
        @if ($errors->any())
            <ul role="alert" class="list-inside list-disc rounded-md bg-red-50 p-4 text-red-800">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        @endif
        <form method="POST" action="{{ route('receiving.store', $order) }}" class="space-y-5 rounded-lg bg-white p-6 shadow-sm">
            @csrf
            <div>
                <h3 class="text-lg font-semibold">{{ $order->supplier->name }} · {{ $order->warehouse->name }}</h3>
                <p class="mt-1 text-gray-600">Inspect the delivery and split each line. Accepted units go into stock immediately. Rejected units never do, and quarantined units wait for a decision on the Inspections page. Leave undelivered items blank.</p>
                <p class="mt-2 text-gray-600">Enter the lot number and expiry date from the box to record the batch. Leave the lot number blank if the product has none.</p>
                <p class="mt-2 text-gray-700">Over-delivery tolerance <strong>{{ $order->tolerance_percent }}%</strong> per product across all deliveries. Extra units are rounded down.</p>
            </div>
            <div>
                <x-input-label for="delivery_reference" value="Delivery note number" />
                <x-text-input id="delivery_reference" name="delivery_reference" class="mt-1 w-full sm:w-72" :value="old('delivery_reference')" maxlength="80" required />
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-right tabular-nums">
                    <thead class="bg-gray-50 text-xs uppercase text-gray-600">
                        <tr>
                            <th class="p-3 text-left">Product</th>
                            <th class="p-3">Ordered</th>
                            <th class="p-3">Received</th>
                            <th class="p-3">Outstanding</th>
                            <th class="p-3">Variance</th>
                            <th class="p-3">Max now</th>
                            <th class="p-3">Accepted now</th>
                            <th class="p-3">Rejected now</th>
                            <th class="p-3">Quarantined now</th>
                            <th class="p-3 text-left">Lot number</th>
                            <th class="p-3 text-left">Expiry date</th>
                            <th class="p-3 text-left">Reason</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        @foreach ($order->items as $item)
                            <tr>
                                <td class="p-3 text-left">{{ $item->product->name }} ({{ $item->product->sku }})</td>
                                <td class="p-3">{{ $item->ordered_quantity }} {{ $item->product->unit_of_measure }}</td>
                                <td class="p-3">{{ $item->receivedQuantity() }}</td>
                                <td class="p-3">{{ $item->outstandingQuantity() }}</td>
                                <td class="whitespace-nowrap p-3">{{ $item->varianceLabel() }}</td>
                                @php($allowance = $item->remainingAllowance($order->tolerance_percent))
                                <td class="p-3 font-semibold">{{ $allowance }}</td>
                                <td class="p-3">
                                    @if ($allowance > 0)
                                        <x-text-input type="number" name="quantities[{{ $item->id }}]" min="1" step="1" :max="$allowance"
                                            aria-label="Accepted units of {{ $item->product->sku }}" class="w-28 text-right text-sm" :value="old('quantities.'.$item->id)" />
                                    @elseif ($item->heldQuantity() > 0)
                                        <span class="text-amber-700">{{ $item->heldQuantity() }} in quarantine</span>
                                    @else
                                        <span class="text-green-700">Complete</span>
                                    @endif
                                </td>
                                <td class="p-3">
                                    @if ($allowance > 0)
                                        <x-text-input type="number" name="rejected[{{ $item->id }}]" min="1" step="1"
                                            aria-label="Rejected units of {{ $item->product->sku }}" class="w-24 text-right text-sm" :value="old('rejected.'.$item->id)" />
                                    @endif
                                </td>
                                <td class="p-3">
                                    @if ($allowance > 0)
                                        <x-text-input type="number" name="quarantined[{{ $item->id }}]" min="1" step="1"
                                            aria-label="Quarantined units of {{ $item->product->sku }}" class="w-24 text-right text-sm" :value="old('quarantined.'.$item->id)" />
                                    @endif
                                </td>
                                <td class="p-3 text-left">
                                    @if ($allowance > 0)
                                        <x-text-input name="lots[{{ $item->id }}]" maxlength="100"
                                            aria-label="Lot number of {{ $item->product->sku }}" class="w-36 text-sm" :value="old('lots.'.$item->id)" />
                                    @endif
                                </td>
                                <td class="p-3 text-left">
                                    @if ($allowance > 0)
                                        <x-text-input type="date" name="expiries[{{ $item->id }}]"
                                            aria-label="Expiry date of {{ $item->product->sku }}" class="w-40 text-sm" :value="old('expiries.'.$item->id)" />
                                    @endif
                                </td>
                                <td class="p-3 text-left">
                                    @if ($allowance > 0)
                                        <x-text-input name="reasons[{{ $item->id }}]" maxlength="1000" placeholder="If rejected or quarantined"
                                            aria-label="Reason for {{ $item->product->sku }}" class="w-56 text-sm" :value="old('reasons.'.$item->id)" />
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <x-primary-button>Record delivery</x-primary-button>
        </form>
        <a class="inline-block font-medium text-indigo-700 hover:underline" href="{{ route('receiving.index') }}">Back to receiving</a>
    </div>
</x-app-layout>