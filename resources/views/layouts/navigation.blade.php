@php
    $user = Auth::user();
    $headingClass = 'px-5 pt-4 pb-1 text-xs font-semibold uppercase tracking-wider text-gray-400';
@endphp

<nav x-data="{ open: false }" class="bg-white border-b border-gray-200 lg:border-b-0 lg:border-r lg:fixed lg:inset-y-0 lg:left-0 lg:w-56 lg:flex lg:flex-col">
    <!-- Logo, with the menu button on small screens -->
    <div class="flex items-center justify-between h-16 px-4 shrink-0">
        <a href="{{ route('dashboard') }}" class="flex items-center gap-2">
            <x-application-logo class="h-9 w-9" />
            <span class="text-lg font-semibold text-gray-800">StockWise</span>
        </a>

        <button type="button" @click="open = ! open" :aria-expanded="open" aria-label="Menu" class="p-2 rounded-md text-gray-500 hover:bg-gray-100 lg:hidden">
            <svg class="h-6 w-6" stroke="currentColor" fill="none" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
            </svg>
        </button>
    </div>

    <!-- Always shown on large screens, opened with the button on small ones -->
    <div :class="{ 'hidden': ! open }" class="hidden lg:flex lg:flex-col lg:flex-1 lg:min-h-0">
        <div class="pb-4 lg:flex-1 lg:overflow-y-auto">
            <x-nav-link :href="route('dashboard')" :active="request()->routeIs('dashboard')">
                {{ __('Dashboard') }}
            </x-nav-link>

            <!-- Inventory (every user can open Warehouses, so the heading always shows) -->
            <div class="{{ $headingClass }}">{{ __('Inventory') }}</div>
            @if ($user->hasRole('admin', 'warehouse_staff', 'procurement_officer', 'approver', 'auditor'))
                <x-nav-link :href="route('products.index')" :active="request()->routeIs('products.*')">
                    {{ __('Products') }}
                </x-nav-link>
            @endif
            <x-nav-link :href="route('warehouses.index')" :active="request()->routeIs('warehouses.*', 'ledger.*')">
                {{ __('Warehouses') }}
            </x-nav-link>
            @if ($user->hasRole('admin', 'warehouse_staff', 'procurement_officer', 'approver', 'auditor'))
                <x-nav-link :href="route('transfers.index')" :active="request()->routeIs('transfers.*')">
                    {{ __('Transfers') }}
                </x-nav-link>
            @endif
            @if ($user->canViewStockAvailability())
                <x-nav-link :href="route('stock-availability.index')" :active="request()->routeIs('stock-availability.*')">
                    {{ __('Availability') }}
                </x-nav-link>
            @endif
            @if ($user->canViewAlerts())
                <x-nav-link :href="route('alerts.index')" :active="request()->routeIs('alerts.*', 'reorder-rules.*', 'reorder-planning.*')">
                    {{ __('Alerts') }}
                </x-nav-link>
            @endif
            @if ($user->hasRole('admin', 'warehouse_staff', 'procurement_officer', 'approver', 'auditor'))
                <x-nav-link :href="route('batches.index')" :active="request()->routeIs('batches.*')">
                    {{ __('Batches') }}
                </x-nav-link>
            @endif
            @if ($user->hasRole('admin', 'warehouse_staff', 'approver', 'auditor'))
                <x-nav-link :href="route('stocktakes.index')" :active="request()->routeIs('stocktakes.*')">
                    {{ __('Stocktakes') }}
                </x-nav-link>
            @endif

            <!-- Purchasing -->
            @if ($user->canViewSuppliers() || $user->canViewInspections() || $user->canViewBudgets())
                <div class="{{ $headingClass }}">{{ __('Purchasing') }}</div>
            @endif
            @if ($user->canViewSuppliers())
                <x-nav-link :href="route('suppliers.index')" :active="request()->routeIs('suppliers.*')">
                    {{ __('Suppliers') }}
                </x-nav-link>
            @endif
            @if ($user->canViewPurchaseOrders())
                <x-nav-link :href="route('purchase-orders.index')" :active="request()->routeIs('purchase-orders.*')">
                    {{ __('Purchase Orders') }}
                </x-nav-link>
            @endif
            @if ($user->canManageLedger())
                <x-nav-link :href="route('receiving.index')" :active="request()->routeIs('receiving.*', 'inspections.*')">
                    {{ __('Receiving') }}
                </x-nav-link>
            @elseif ($user->canViewInspections())
                <x-nav-link :href="route('inspections.index')" :active="request()->routeIs('inspections.*')">
                    {{ __('Inspections') }}
                </x-nav-link>
            @endif
            @if ($user->canViewBudgets())
                <x-nav-link :href="route('budgets.index')" :active="request()->routeIs('budgets.*', 'approval-thresholds.*')">
                    {{ __('Budgets') }}
                </x-nav-link>
            @endif

            <!-- Records -->
            @if ($user->role)
                <div class="{{ $headingClass }}">{{ __('Records') }}</div>
                <x-nav-link :href="route('reports.index')" :active="request()->routeIs('reports.*')">
                    {{ __('Reports') }}
                </x-nav-link>
            @endif
            @if ($user->hasRole('admin', 'auditor'))
                <x-nav-link :href="route('audit.index')" :active="request()->routeIs('audit.*')">
                    {{ __('Audit Log') }}
                </x-nav-link>
            @endif
        </div>

        <!-- Signed-in user -->
        <div class="px-5 py-3 border-t border-gray-200 shrink-0">
            <div class="text-sm font-medium text-gray-800 truncate">{{ $user->name }}</div>
            <div class="mt-1 flex gap-4 text-sm text-gray-500">
                <a href="{{ route('profile.edit') }}" class="hover:text-gray-800">{{ __('Profile') }}</a>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="hover:text-gray-800">{{ __('Log Out') }}</button>
                </form>
            </div>
        </div>
    </div>
</nav>
