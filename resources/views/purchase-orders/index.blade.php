<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-xl font-semibold text-gray-800">Purchase orders</h2>
            @if (auth()->user()->canManagePurchaseOrders())
                <a href="{{ route('purchase-orders.create') }}" class="rounded-md bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700">New purchase order</a>
            @endif
        </div>
    </x-slot>

    <div class="mx-auto max-w-7xl space-y-4 px-4 py-8 sm:px-6 lg:px-8">
        <div class="overflow-x-auto rounded-lg bg-white shadow-sm">
            <table class="w-full text-left text-sm text-gray-700">
                <thead class="bg-gray-50 text-xs uppercase">
                    <tr>
                        <th class="p-4">Order</th>
                        <th class="p-4">Supplier</th>
                        <th class="p-4">Warehouse</th>
                        <th class="p-4">Status</th>
                        <th class="p-4 text-right">Items</th>
                        <th class="p-4 text-right">Total</th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                    @forelse ($orders as $order)
                        <tr>
                            <td class="whitespace-nowrap p-4">
                                <a class="font-medium text-indigo-700 hover:underline" href="{{ route('purchase-orders.show', $order) }}">PO-{{ $order->id }}</a>
                            </td>
                            <td class="p-4">{{ $order->supplier->name }}</td>
                            <td class="p-4">{{ $order->warehouse->name }}</td>
                            <td class="p-4">{{ ucfirst(str_replace('_', ' ', $order->status)) }}</td>
                            <td class="p-4 text-right">{{ $order->items_count }}</td>
                            <td class="p-4 text-right tabular-nums">{{ $order->total_amount }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="p-8 text-center text-gray-500">No purchase orders yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $orders->links() }}
    </div>
</x-app-layout>
