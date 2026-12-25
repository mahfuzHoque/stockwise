@if ($order->receipts->isNotEmpty())
    <section class="space-y-3 rounded-lg bg-white p-6 shadow-sm">
        <h3 class="text-lg font-semibold">Delivery history</h3>
        @foreach ($order->receipts as $receipt)
            <div class="border-t pt-3">
                <p class="font-medium">{{ $receipt->delivery_reference }} · {{ $receipt->receiver->name }} · {{ $receipt->created_at->format('d M Y, H:i') }}</p>
                @foreach ($receipt->items as $line)
                    <p class="text-gray-600">{{ $line->orderItem->product->sku }} · {{ $line->quantity }} accepted · Ledger #{{ $line->stock_ledger_id }}</p>
                @endforeach
            </div>
        @endforeach
    </section>
@endif

@if ($order->readyForDelivery() && auth()->user()->canManageLedger())
    <p><a class="font-medium text-indigo-700 hover:underline" href="{{ route('receiving.create', $order) }}">Receive delivery</a></p>
@endif

@if ($order->finalized_at)
    <section class="space-y-2 rounded-lg bg-white p-6 shadow-sm">
        <p class="font-semibold">{{ ucfirst($order->status) }} by {{ $order->finalizedBy->name }} · {{ $order->finalized_at->format('d M Y, H:i') }}</p>
        @if ($order->cancellation_reason !== null)
            <p class="break-words">{{ $order->cancellation_reason }}</p>
        @endif
    </section>
@elseif (auth()->user()->canManagePurchaseOrders())
    @if ($order->canTransitionTo('cancelled') && $order->receipts->isEmpty())
        <details class="rounded-lg bg-white p-5 shadow-sm">
            <summary class="cursor-pointer font-medium text-red-700">Cancel purchase order</summary>
            <form method="POST" action="{{ route('purchase-orders.cancel', $order) }}" class="mt-4 space-y-3">
                @csrf
                @method('PATCH')
                @if ($order->status === 'approved' && $order->budget_id)
                    <p>Cancellation will reverse the charge of {{ $order->total_amount }} against the original budget.</p>
                @endif
                <x-input-label for="cancellation_reason" value="Reason for cancellation" />
                <textarea name="cancellation_reason" id="cancellation_reason" required maxlength="1000" rows="2"
                    class="w-full rounded-md border-gray-300 text-sm">{{ old('cancellation_reason') }}</textarea>
                <button class="rounded-md bg-red-700 px-4 py-2 font-medium text-white hover:bg-red-800">Confirm cancellation</button>
            </form>
        </details>
    @elseif ($order->canTransitionTo('closed') && $order->fullyReceived())
        <form method="POST" action="{{ route('purchase-orders.close', $order) }}">
            @csrf
            @method('PATCH')
            <x-primary-button>Close purchase order</x-primary-button>
        </form>
    @endif
@endif
