@if ($order->receipts->isNotEmpty())
    <section class="space-y-3 rounded-lg bg-white p-6 shadow-sm">
        <h3 class="text-lg font-semibold">Delivery history</h3>
        @foreach ($order->receipts as $receipt)
            <div class="border-t pt-3">
                <p class="font-medium">{{ $receipt->delivery_reference }} · {{ $receipt->receiver->name }} · {{ $receipt->created_at->format('d M Y, H:i') }}</p>
                @foreach ($receipt->items as $line)
                    <p class="text-gray-600">{{ $line->orderItem->product->sku }} · {{ $line->quantity }} accepted · Ledger #{{ $line->stock_ledger_id }}</p>
                @endforeach
                @foreach ($receipt->inspections as $inspection)
                    @if ($inspection->rejected_quantity + $inspection->quarantined_quantity > 0)
                        <p class="break-words text-amber-800">{{ $inspection->orderItem->product->sku }} · {{ $inspection->rejected_quantity }} rejected · {{ $inspection->quarantined_quantity }} quarantined · {{ $inspection->reason }}</p>
                    @endif
                @endforeach
            </div>
        @endforeach
    </section>
@endif

@if ($order->readyForDelivery() && auth()->user()->canManageLedger())
    <p><a class="font-medium text-indigo-700 hover:underline" href="{{ route('receiving.create', $order) }}">Receive delivery</a></p>
@endif

@if ($order->hasHeldUnits())
    <p class="rounded-md bg-amber-50 p-4 text-amber-800">Some units are in quarantine. Release or reject them on the <a class="font-medium underline" href="{{ route('inspections.index') }}">Inspections page</a> before closing this order.</p>
@endif

@if ($order->finalized_at)
    <section class="space-y-2 rounded-lg bg-white p-6 shadow-sm">
        <p class="font-semibold">{{ ucfirst($order->status) }} by {{ $order->finalizedBy->name }} · {{ $order->finalized_at->format('d M Y, H:i') }}</p>
        @if ($order->status === 'closed' && $order->cancellation_reason !== null)
            <h3 class="font-semibold">Outstanding quantities cancelled</h3>
            <p>The variance still shows the difference between ordered and received units.</p>
            @if ($order->budget_id)
                <p>Budget released <strong>{{ $order->unreceivedAmount() }}</strong> · {{ $order->budget->name }}</p>
            @endif
        @endif
        @if ($order->cancellation_reason !== null)
            <p class="break-words"><strong>Reason</strong> · {{ $order->cancellation_reason }}</p>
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
    @elseif ($order->canCancelRemainder())
        <details class="rounded-lg bg-white p-5 shadow-sm" @if ($errors->hasAny(['cancellation_reason', 'receipt_count', 'budget'])) open @endif>
            <summary class="cursor-pointer font-semibold text-red-700">Cancel outstanding quantities</summary>
            <form method="POST" action="{{ route('purchase-orders.cancel-remainder', $order) }}" class="mt-4 space-y-4">
                @csrf
                @method('PATCH')
                <input type="hidden" name="receipt_count" value="{{ $order->receipts->count() }}">
                <p>This closes the order and stops further deliveries. Stock and previous receipts stay unchanged.</p>
                <ul class="divide-y rounded-md border border-gray-200">
                    @foreach ($order->items as $item)
                        @if ($item->outstandingQuantity() > 0)
                            <li class="flex flex-wrap justify-between gap-2 p-3">
                                <span>{{ $item->product->name }} ({{ $item->product->sku }})</span>
                                <strong>{{ $item->outstandingQuantity() }} {{ $item->product->unit_of_measure }} to cancel</strong>
                            </li>
                        @endif
                    @endforeach
                </ul>
                @if ($order->budget_id)
                    <p>Budget to release <strong>{{ $order->unreceivedAmount() }}</strong> · {{ $order->budget->name }}</p>
                @endif
                <div>
                    <x-input-label for="cancellation_reason" value="Why are the remaining units being cancelled?" />
                    <textarea id="cancellation_reason" name="cancellation_reason" required maxlength="1000" rows="2"
                        class="mt-1 w-full rounded-md border-gray-300 text-sm">{{ old('cancellation_reason') }}</textarea>
                </div>
                <button type="submit" class="rounded-md bg-red-700 px-4 py-2 font-medium text-white hover:bg-red-800">Cancel remainder and close order</button>
            </form>
        </details>
    @elseif ($order->canTransitionTo('closed') && $order->fullyReceived() && ! $order->hasHeldUnits())
        <form method="POST" action="{{ route('purchase-orders.close', $order) }}">
            @csrf
            @method('PATCH')
            <x-primary-button>Close purchase order</x-primary-button>
        </form>
    @endif
@endif
