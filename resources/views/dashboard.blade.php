<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <h2 class="font-semibold text-xl text-gray-800 leading-tight">
                    Operational Dashboard
                </h2>
                <p class="mt-0.5 text-sm text-gray-500">
                    Role: {{ $role_label }}@if (! $can_act && auth()->user()->role !== null) &mdash; Read-only view @endif
                </p>
            </div>
            @if (auth()->user()->canViewStockAvailability())
                <a href="{{ route('stock-availability.index') }}">
                    <x-secondary-button type="button">Check stock availability</x-secondary-button>
                </a>
            @endif
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
            <x-flash-status />

            @if ($widgets === [])
                <div class="bg-white shadow-sm sm:rounded-lg p-6 text-sm text-gray-600">
                    Your account does not have an operational role assigned yet. Contact an administrator to access dashboard widgets.
                </div>
            @else
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-5">
                    @if (in_array('low_stock_alerts', $widgets, true))
                        <div class="bg-white shadow-sm sm:rounded-lg p-5">
                            <div class="text-xs font-semibold uppercase tracking-wider text-gray-500">Low-Stock Alerts</div>
                            <div class="mt-2 text-2xl font-semibold {{ $data['low_stock_alerts']['count'] > 0 ? 'text-red-600' : 'text-green-700' }}">
                                {{ $data['low_stock_alerts']['count'] }}
                            </div>
                        </div>
                    @endif

                    @if (in_array('near_expiry_batches', $widgets, true))
                        <div class="bg-white shadow-sm sm:rounded-lg p-5">
                            <div class="text-xs font-semibold uppercase tracking-wider text-gray-500">Near-Expiry / Expired</div>
                            <div class="mt-2 text-2xl font-semibold {{ $data['near_expiry_batches']['count'] > 0 ? 'text-amber-600' : 'text-green-700' }}">
                                {{ $data['near_expiry_batches']['count'] }}
                            </div>
                        </div>
                    @endif

                    @if (in_array('pending_pos', $widgets, true))
                        <div class="bg-white shadow-sm sm:rounded-lg p-5">
                            <div class="text-xs font-semibold uppercase tracking-wider text-gray-500">Pending PO Approvals</div>
                            <div class="mt-2 text-2xl font-semibold text-indigo-700">
                                {{ $data['pending_pos']['count'] }}
                            </div>
                        </div>
                    @endif

                    @if (in_array('expected_deliveries', $widgets, true))
                        <div class="bg-white shadow-sm sm:rounded-lg p-5">
                            <div class="text-xs font-semibold uppercase tracking-wider text-gray-500">Expected Deliveries</div>
                            <div class="mt-2 text-2xl font-semibold text-gray-900">
                                {{ $data['expected_deliveries']['count'] }}
                            </div>
                        </div>
                    @endif

                    @if (in_array('recent_activity', $widgets, true))
                        <div class="bg-white shadow-sm sm:rounded-lg p-5">
                            <div class="text-xs font-semibold uppercase tracking-wider text-gray-500">Ledger Entries</div>
                            <div class="mt-2 text-2xl font-semibold text-gray-900">
                                {{ $data['recent_activity']['count'] }}
                            </div>
                        </div>
                    @endif
                </div>

                <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
                    @if (in_array('low_stock_alerts', $widgets, true))
                        @include('dashboard.partials.low-stock-alerts', [
                            'widget' => $data['low_stock_alerts'],
                            'canAct' => $can_act,
                        ])
                    @endif

                    @if (in_array('near_expiry_batches', $widgets, true))
                        @include('dashboard.partials.near-expiry-batches', [
                            'widget' => $data['near_expiry_batches'],
                            'canAct' => $can_act,
                        ])
                    @endif

                    @if (in_array('pending_pos', $widgets, true))
                        @include('dashboard.partials.pending-purchase-orders', [
                            'widget' => $data['pending_pos'],
                            'canAct' => $can_act,
                        ])
                    @endif

                    @if (in_array('expected_deliveries', $widgets, true))
                        @include('dashboard.partials.expected-deliveries', [
                            'widget' => $data['expected_deliveries'],
                            'canAct' => $can_act,
                        ])
                    @endif
                </div>

                @if (in_array('recent_activity', $widgets, true))
                    @include('dashboard.partials.recent-activity', [
                        'widget' => $data['recent_activity'],
                    ])
                @endif
            @endif
        </div>
    </div>
</x-app-layout>
