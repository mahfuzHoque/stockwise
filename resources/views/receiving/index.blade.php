<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <h2 class="text-xl font-semibold text-gray-800">Receiving</h2>
            <a href="{{ route('inspections.index') }}" class="rounded-md border border-gray-300 bg-white px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">Inspections</a>
        </div>
    </x-slot>
    <div class="mx-auto max-w-5xl space-y-4 px-4 py-8 text-sm sm:px-6">
        @if (session('success'))
            <p role="status" class="rounded-md bg-green-50 p-4 text-green-800">{{ session('success') }}</p>
        @endif
        @if ($receipt)
            <section class="space-y-3 rounded-lg bg-white p-5 shadow-sm">
                <h3 class="text-lg font-semibold">PO-{{ $receipt->purchase_order_id }} · Delivery totals to date</h3>
                <div class="overflow-x-auto">
                    <table class="w-full text-right tabular-nums">
                        <thead class="bg-gray-50 text-xs uppercase text-gray-600">
                            <tr>
                                <th class="p-3 text-left">Product</th>
                                <th class="p-3">Ordered</th>
                                <th class="p-3">Received</th>
                                <th class="p-3">Outstanding</th>
                                <th class="p-3">Variance</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            @foreach ($receipt->purchaseOrder->items as $item)
                                <tr>
                                    <td class="p-3 text-left">{{ $item->product->name }} ({{ $item->product->sku }})</td>
                                    <td class="p-3">{{ $item->ordered_quantity }}</td>
                                    <td class="p-3">{{ $item->receivedQuantity() }}</td>
                                    <td class="p-3">{{ $item->outstandingQuantity() }}</td>
                                    <td class="whitespace-nowrap p-3 font-medium">{{ $item->varianceLabel() }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endif
        <h3 class="text-lg font-semibold">Orders awaiting delivery</h3>
        <div class="divide-y rounded-lg bg-white shadow-sm">
            @forelse ($orders as $order)
                <div class="flex flex-wrap items-center justify-between gap-4 p-5">
                    <div>
                        <p class="font-semibold">PO-{{ $order->id }} · {{ $order->supplier->name }}</p>
                        <p class="text-gray-600">{{ $order->warehouse->name }} · {{ $order->expected_delivery_date?->format('d M Y') ?? 'Unscheduled' }} · {{ ucfirst(str_replace('_', ' ', $order->status)) }}</p>
                    </div>
                    <a class="font-medium text-indigo-700 hover:underline" href="{{ route('receiving.create', $order) }}">Receive delivery</a>
                </div>
            @empty
                <p class="p-6 text-gray-600">No approved orders awaiting delivery.</p>
            @endforelse
        </div>
        {{ $orders->links() }}
    </div>
</x-app-layout>
