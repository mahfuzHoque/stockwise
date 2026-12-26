<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-xl font-semibold text-gray-800">PO-{{ $order->id }} &middot; {{ ucfirst(str_replace('_', ' ', $order->status)) }}</h2>
            @if ($order->isDraft() && auth()->user()->canManagePurchaseOrders())
                <a href="{{ route('purchase-orders.edit', $order) }}" class="rounded-md bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700">Edit draft</a>
            @endif
        </div>
    </x-slot>

    <div class="mx-auto max-w-5xl space-y-5 px-4 py-8 text-sm sm:px-6">
        @if (session('success'))
            <p role="status" class="rounded-md bg-green-50 p-4 text-green-800">{{ session('success') }}</p>
        @endif
        @if ($errors->any())
            <ul role="alert" class="list-inside list-disc rounded-md bg-red-50 p-4 text-red-800">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        @endif
        <dl class="grid gap-5 rounded-lg bg-white p-6 shadow-sm sm:grid-cols-2">
            <div><dt class="text-gray-500">Supplier</dt><dd class="font-semibold">{{ $order->supplier->name }}</dd></div>
            <div><dt class="text-gray-500">Destination</dt><dd class="font-semibold">{{ $order->warehouse->name }}</dd></div>
            <div><dt class="text-gray-500">Created by</dt><dd>{{ $order->creator->name }}</dd></div>
            <div><dt class="text-gray-500">Expected delivery</dt><dd>{{ $order->expected_delivery_date?->format('d M Y') ?? 'Unscheduled' }}</dd></div>
            <div><dt class="text-gray-500">Over-delivery tolerance</dt><dd>{{ $order->tolerance_percent }}% per line</dd></div>
        </dl>
        <div class="overflow-x-auto rounded-lg bg-white shadow-sm">
            <table class="w-full text-right tabular-nums">
                <thead class="bg-gray-50 text-xs uppercase text-gray-600">
                    <tr>
                        <th class="p-4 text-left">Product</th>
                        <th class="p-4">Ordered</th>
                        <th class="p-4">Received</th>
                        <th class="p-4">Cancelled</th>
                        <th class="p-4">Outstanding</th>
                        <th class="p-4">Variance</th>
                        <th class="p-4">Unit price</th>
                        <th class="p-4">Amount</th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                    @foreach ($order->items as $item)
                        <tr>
                            <td class="p-4 text-left">{{ $item->product->name }} <span class="text-gray-500">({{ $item->product->sku }})</span></td>
                            <td class="p-4">{{ $item->ordered_quantity }} {{ $item->product->unit_of_measure }}</td>
                            <td class="p-4">{{ $item->receivedQuantity() }}</td>
                            <td class="p-4">{{ $order->receipts->isEmpty() ? '—' : $item->cancelled_quantity }}</td>
                            <td class="p-4">{{ in_array($order->status, ['rejected', 'cancelled'], true) ? '—' : $item->outstandingQuantity() }}</td>
                            <td class="whitespace-nowrap p-4">{{ $order->receipts->isEmpty() ? '—' : $item->varianceLabel() }}</td>
                            <td class="p-4">{{ $item->unit_price }}</td>
                            <td class="p-4">{{ $item->lineTotal() }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot class="border-t bg-gray-50 font-semibold">
                    <tr><th colspan="7" class="p-4">Order total</th><td class="p-4">{{ $order->total_amount }}</td></tr>
                </tfoot>
            </table>
        </div>
        @include('purchase-orders._review')
        @include('purchase-orders._fulfillment')
        <a class="inline-block font-medium text-indigo-700 hover:underline" href="{{ route('purchase-orders.index') }}">All purchase orders</a>
    </div>
</x-app-layout>
