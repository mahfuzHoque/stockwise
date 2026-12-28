<nav x-data="{ open: false }" class="bg-white border-b border-gray-100">
    <!-- Primary Navigation Menu -->
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex justify-between h-16">
            <div class="flex">
                <!-- Logo -->
                <div class="shrink-0 flex items-center">
                    <a href="{{ route('dashboard') }}">
                        <x-application-logo class="block h-9 w-auto fill-current text-gray-800" />
                    </a>
                </div>

                <!-- Navigation Links -->
                <div class="hidden space-x-5 xl:-my-px xl:ms-8 xl:flex">
                    <x-nav-link :href="route('dashboard')" :active="request()->routeIs('dashboard')">
                        {{ __('Dashboard') }}
                    </x-nav-link>
                    <x-nav-link :href="route('products.index')" :active="request()->routeIs('products.*')">
                        {{ __('Products') }}
                    </x-nav-link>
                    <x-nav-link :href="route('warehouses.index')" :active="request()->routeIs('warehouses.*', 'ledger.*')">
                        {{ __('Warehouses') }}
                    </x-nav-link>
                    @if (Auth::user()->canViewStockAvailability())
                        <x-nav-link :href="route('stock-availability.index')" :active="request()->routeIs('stock-availability.*')">
                            {{ __('Availability') }}
                        </x-nav-link>
                    @endif
                    @if (Auth::user()->canViewAlerts())
                        <x-nav-link :href="route('alerts.index')" :active="request()->routeIs('alerts.*', 'reorder-rules.*', 'reorder-planning.*')">
                            {{ __('Alerts') }}
                        </x-nav-link>
                    @endif
                    @if (Auth::user()->canViewSuppliers())
                        <x-nav-link :href="route('suppliers.index')" :active="request()->routeIs('suppliers.*')">
                            {{ __('Suppliers') }}
                        </x-nav-link>
                    @endif
                    @if (Auth::user()->canViewPurchaseOrders())
                        <x-nav-link :href="route('purchase-orders.index')" :active="request()->routeIs('purchase-orders.*')">
                            {{ __('Purchase Orders') }}
                        </x-nav-link>
                    @endif
                    @if (Auth::user()->canManageLedger())
                        <x-nav-link :href="route('receiving.index')" :active="request()->routeIs('receiving.*', 'inspections.*')">
                            {{ __('Receiving') }}
                        </x-nav-link>
                    @endif
                    @if (Auth::user()->canViewInspections() && ! Auth::user()->canManageLedger())
                        <x-nav-link :href="route('inspections.index')" :active="request()->routeIs('inspections.*')">
                            {{ __('Inspections') }}
                        </x-nav-link>
                    @endif
                    @if (Auth::user()->canViewBudgets())
                        <x-nav-link :href="route('budgets.index')" :active="request()->routeIs('budgets.*', 'approval-thresholds.*')">
                            {{ __('Budgets') }}
                        </x-nav-link>
                    @endif


                    @if (Auth::user()->hasRole('admin', 'warehouse_staff', 'procurement_officer', 'approver', 'auditor'))
                        <x-nav-link :href="route('batches.index')" :active="request()->routeIs('batches.*')">
                            {{ __('Batches') }}
                        </x-nav-link>
                    @endif
                    @if (Auth::user()->hasRole('admin', 'warehouse_staff', 'approver', 'auditor'))
                        <x-nav-link :href="route('stocktakes.index')" :active="request()->routeIs('stocktakes.*')">
                            {{ __('Stocktakes') }}
                        </x-nav-link>
                    @endif
                    @if (Auth::user()->role)
                        <x-nav-link :href="route('reports.index')" :active="request()->routeIs('reports.*')">
                            {{ __('Reports') }}
                        </x-nav-link>
                    @endif
                    @if (Route::has('audit.index') && Auth::user()->hasRole('admin', 'auditor'))
                        <x-nav-link :href="route('audit.index')" :active="request()->routeIs('audit.*')">
                            {{ __('Audit Log') }}
                        </x-nav-link>
                    @endif

                    
                </div>
            </div>

            <!-- Settings Dropdown -->
            <div class="hidden xl:flex xl:items-center xl:ms-6">
                <x-dropdown align="right" width="48">
                    <x-slot name="trigger">
                        <button class="inline-flex items-center px-3 py-2 border border-transparent text-sm leading-4 font-medium rounded-md text-gray-500 bg-white hover:text-gray-700 focus:outline-none transition ease-in-out duration-150">
                            <div>{{ Auth::user()->name }}</div>

                            <div class="ms-1">
                                <svg class="fill-current h-4 w-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20">
                                    <path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd" />
                                </svg>
                            </div>
                        </button>
                    </x-slot>

                    <x-slot name="content">
                        <x-dropdown-link :href="route('profile.edit')">
                            {{ __('Profile') }}
                        </x-dropdown-link>

                        <!-- Authentication -->
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf

                            <x-dropdown-link :href="route('logout')"
                                    onclick="event.preventDefault();
                                                this.closest('form').submit();">
                                {{ __('Log Out') }}
                            </x-dropdown-link>
                        </form>
                    </x-slot>
                </x-dropdown>
            </div>

            <!-- Hamburger -->
            <div class="-me-2 flex items-center xl:hidden">
                <button @click="open = ! open" class="inline-flex items-center justify-center p-2 rounded-md text-gray-400 hover:text-gray-500 hover:bg-gray-100 focus:outline-none focus:bg-gray-100 focus:text-gray-500 transition duration-150 ease-in-out">
                    <svg class="h-6 w-6" stroke="currentColor" fill="none" viewBox="0 0 24 24">
                        <path :class="{'hidden': open, 'inline-flex': ! open }" class="inline-flex" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                        <path :class="{'hidden': ! open, 'inline-flex': open }" class="hidden" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>
        </div>
    </div>

    <!-- Responsive Navigation Menu -->
    <div :class="{'block': open, 'hidden': ! open}" class="hidden xl:hidden">
        <div class="pt-2 pb-3 space-y-1">
            <x-responsive-nav-link :href="route('dashboard')" :active="request()->routeIs('dashboard')">
                {{ __('Dashboard') }}
            </x-responsive-nav-link>
            <x-responsive-nav-link :href="route('products.index')" :active="request()->routeIs('products.*')">
                {{ __('Products') }}
            </x-responsive-nav-link>
            <x-responsive-nav-link :href="route('warehouses.index')" :active="request()->routeIs('warehouses.*')">
                {{ __('Warehouses') }}
            </x-responsive-nav-link>
            @if (Auth::user()->canViewLedger())
                <x-responsive-nav-link :href="route('ledger.index')" :active="request()->routeIs('ledger.*')">
                    {{ __('Ledger') }}
                </x-responsive-nav-link>
            @endif
            @if (Auth::user()->canViewStockAvailability())
                <x-responsive-nav-link :href="route('stock-availability.index')" :active="request()->routeIs('stock-availability.*')">
                    {{ __('Availability') }}
                </x-responsive-nav-link>
            @endif
            @if (Auth::user()->canViewAlerts())
                <x-responsive-nav-link :href="route('alerts.index')" :active="request()->routeIs('alerts.*', 'reorder-rules.*', 'reorder-planning.*')">
                    {{ __('Alerts') }}
                </x-responsive-nav-link>
            @endif
            @if (Auth::user()->canViewSuppliers())
                <x-responsive-nav-link :href="route('suppliers.index')" :active="request()->routeIs('suppliers.*')">
                    {{ __('Suppliers') }}
                </x-responsive-nav-link>
            @endif
            @if (Auth::user()->canViewPurchaseOrders())
                <x-responsive-nav-link :href="route('purchase-orders.index')" :active="request()->routeIs('purchase-orders.*')">
                    {{ __('Purchase Orders') }}
                </x-responsive-nav-link>
            @endif
            @if (Auth::user()->canManageLedger())
                <x-responsive-nav-link :href="route('receiving.index')" :active="request()->routeIs('receiving.*')">
                    {{ __('Receiving') }}
                </x-responsive-nav-link>
            @endif
            @if (Auth::user()->canViewInspections())
                <x-responsive-nav-link :href="route('inspections.index')" :active="request()->routeIs('inspections.*')">
                    {{ __('Inspections') }}
                </x-responsive-nav-link>
            @endif
            @if (Auth::user()->canViewBudgets())
                <x-responsive-nav-link :href="route('budgets.index')" :active="request()->routeIs('budgets.*', 'approval-thresholds.*')">
                    {{ __('Budgets') }}
                </x-responsive-nav-link>
            @endif
            

            @if (Auth::user()->hasRole('admin', 'warehouse_staff', 'procurement_officer', 'approver', 'auditor'))
                <x-responsive-nav-link :href="route('batches.index')" :active="request()->routeIs('batches.*')">
                    {{ __('Batches') }}
                </x-responsive-nav-link>
            @endif
            @if (Auth::user()->hasRole('admin', 'warehouse_staff', 'approver', 'auditor'))
                <x-responsive-nav-link :href="route('stocktakes.index')" :active="request()->routeIs('stocktakes.*')">
                    {{ __('Stocktakes') }}
                </x-responsive-nav-link>
            @endif
            @if (Auth::user()->role)
                <x-responsive-nav-link :href="route('reports.index')" :active="request()->routeIs('reports.*')">
                    {{ __('Reports') }}
                </x-responsive-nav-link>
            @endif
            @if (Route::has('audit.index') && Auth::user()->hasRole('admin', 'auditor'))
                <x-responsive-nav-link :href="route('audit.index')" :active="request()->routeIs('audit.*')">
                    {{ __('Audit Log') }}
                </x-responsive-nav-link>
            @endif




        </div>

        <!-- Responsive Settings Options -->
        <div class="pt-4 pb-1 border-t border-gray-200">
            <div class="px-4">
                <div class="font-medium text-base text-gray-800">{{ Auth::user()->name }}</div>
                <div class="font-medium text-sm text-gray-500">{{ Auth::user()->email }}</div>
            </div>

            <div class="mt-3 space-y-1">
                <x-responsive-nav-link :href="route('profile.edit')">
                    {{ __('Profile') }}
                </x-responsive-nav-link>

                <!-- Authentication -->
                <form method="POST" action="{{ route('logout') }}">
                    @csrf

                    <x-responsive-nav-link :href="route('logout')"
                            onclick="event.preventDefault();
                                        this.closest('form').submit();">
                        {{ __('Log Out') }}
                    </x-responsive-nav-link>
                </form>
            </div>
        </div>
    </div>
</nav>
