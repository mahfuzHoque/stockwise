<x-app-layout>
    <x-slot name="header">
        <h2 class="text-xl font-semibold text-gray-800">Receiving</h2>
    </x-slot>
    <div class="mx-auto max-w-5xl space-y-4 px-4 py-8 text-sm sm:px-6">
        @if (session('success'))
            <p role="status" class="rounded-md bg-green-50 p-4 text-green-800">{{ session('success') }}</p>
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
