<div class="bg-white shadow-sm sm:rounded-lg overflow-hidden">
    <div class="flex items-center justify-between border-b border-gray-100 px-6 py-4">
        <div>
            <h3 class="text-base font-semibold text-gray-900">Pending POs &amp; Approvals</h3>
            <p class="text-xs text-gray-500">Submitted purchase orders awaiting review</p>
        </div>
        @if (Route::has('purchase-orders.index') && auth()->user()->canViewPurchaseOrders())
            <a href="{{ route('purchase-orders.index') }}" class="text-sm text-indigo-600 hover:text-indigo-900">View all POs</a>
        @endif
    </div>

    @if (! $widget['available'])
        <div class="p-6 text-sm text-gray-500">
            {{ $widget['reason'] }}
        </div>
    @else
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                    <tr>
                        <th class="px-4 py-3">PO #</th>
                        <th class="px-4 py-3">Supplier</th>
                        <th class="px-4 py-3 text-right">Total</th>
                        <th class="px-4 py-3">Required Approver</th>
                        @if (auth()->user()->canViewPurchaseOrders())
                            <th class="px-4 py-3"></th>
                        @endif
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($widget['items'] as $order)
                        <tr>
                            <td class="px-4 py-3 font-medium text-gray-900">PO-{{ $order->id }}</td>
                            <td class="px-4 py-3">{{ $order->supplier?->name ?? '—' }}</td>
                            <td class="px-4 py-3 text-right font-medium">{{ number_format((float) $order->total_amount, 2) }}</td>
                            <td class="px-4 py-3">
                                <span class="inline-flex rounded-full bg-indigo-100 px-2 py-0.5 text-xs font-semibold text-indigo-800">
                                    {{ $widget['role_labels'][$order->requires_approval_role] ?? ucfirst(str_replace('_', ' ', (string) $order->requires_approval_role)) }}
                                </span>
                            </td>
                            @if (auth()->user()->canViewPurchaseOrders())
                                <td class="px-4 py-3 text-right whitespace-nowrap">
                                    <a href="{{ route('purchase-orders.show', $order) }}" class="text-indigo-600 hover:text-indigo-900">
                                        {{ $canAct && $order->canBeReviewedBy(auth()->user()) ? 'Review' : 'View' }}
                                    </a>
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-4 py-6 text-center text-gray-500">No purchase orders awaiting approval.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @endif
</div>
