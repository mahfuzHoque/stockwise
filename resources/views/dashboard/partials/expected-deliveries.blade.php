<div class="bg-white shadow-sm sm:rounded-lg overflow-hidden">
    <div class="flex items-center justify-between border-b border-gray-100 px-6 py-4">
        <div>
            <h3 class="text-base font-semibold text-gray-900">Expected Deliveries</h3>
            <p class="text-xs text-gray-500">Approved purchase orders and in-transit warehouse transfers</p>
        </div>
        <div class="flex items-center gap-3 text-sm">
            @if ($canAct && auth()->user()->canManageLedger() && Route::has('receiving.index'))
                <a href="{{ route('receiving.index') }}" class="text-indigo-600 hover:text-indigo-900">Receiving</a>
            @endif
            @if (Route::has('transfers.index') && auth()->user()->hasRole('admin', 'warehouse_staff', 'procurement_officer', 'approver', 'auditor'))
                <a href="{{ route('transfers.index') }}" class="text-gray-600 hover:text-gray-900">Transfers</a>
            @endif
        </div>
    </div>

    <div class="divide-y divide-gray-200">
        <div>
            <div class="bg-gray-50 px-4 py-2 text-xs font-semibold uppercase tracking-wider text-gray-500">
                Purchase Orders ({{ $widget['purchase_orders_count'] }})
            </div>
            @if (! $widget['purchase_orders_available'])
                <div class="px-4 py-4 text-sm text-gray-500">{{ $widget['purchase_orders_reason'] }}</div>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-100 text-sm">
                        <tbody class="divide-y divide-gray-100">
                            @forelse ($widget['purchase_orders'] as $order)
                                <tr>
                                    <td class="px-4 py-2.5 font-medium text-gray-900">PO-{{ $order->id }}</td>
                                    <td class="px-4 py-2.5">{{ $order->supplier?->name ?? '—' }} &rarr; {{ $order->warehouse?->name ?? '—' }}</td>
                                    <td class="px-4 py-2.5 whitespace-nowrap text-gray-600">
                                        {{ $order->expected_delivery_date?->format('d M Y') ?? 'No ETA' }}
                                    </td>
                                    <td class="px-4 py-2.5">
                                        <span class="inline-flex rounded-full bg-blue-100 px-2 py-0.5 text-xs font-semibold text-blue-800">
                                            {{ ucfirst(str_replace('_', ' ', $order->status)) }}
                                        </span>
                                    </td>
                                    <td class="px-4 py-2.5 text-right whitespace-nowrap">
                                        @if ($canAct && auth()->user()->canManageLedger() && Route::has('receiving.create'))
                                            <a href="{{ route('receiving.create', $order) }}" class="text-indigo-600 hover:text-indigo-900">Receive</a>
                                        @elseif (auth()->user()->canViewPurchaseOrders() && Route::has('purchase-orders.show'))
                                            <a href="{{ route('purchase-orders.show', $order) }}" class="text-indigo-600 hover:text-indigo-900">View</a>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="px-4 py-4 text-center text-gray-500">No expected purchase order deliveries.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        <div>
            <div class="bg-gray-50 px-4 py-2 text-xs font-semibold uppercase tracking-wider text-gray-500">
                In-Transit Transfers ({{ $widget['transfers_count'] }})
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-100 text-sm">
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($widget['transfers'] as $transfer)
                            <tr>
                                <td class="px-4 py-2.5 font-medium text-gray-900">{{ $transfer->transfer_number }}</td>
                                <td class="px-4 py-2.5">
                                    {{ $transfer->sourceWarehouse?->name ?? '—' }} &rarr; {{ $transfer->destinationWarehouse?->name ?? '—' }}
                                </td>
                                <td class="px-4 py-2.5">
                                    <span class="inline-flex rounded-full bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-800">
                                        {{ ucfirst(str_replace('_', ' ', $transfer->status)) }}
                                    </span>
                                </td>
                                <td class="px-4 py-2.5 text-right whitespace-nowrap">
                                    @if (Route::has('transfers.show') && auth()->user()->hasRole('admin', 'warehouse_staff', 'procurement_officer', 'approver', 'auditor'))
                                        <a href="{{ route('transfers.show', $transfer) }}" class="text-indigo-600 hover:text-indigo-900">View</a>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="px-4 py-4 text-center text-gray-500">No in-transit warehouse transfers.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
