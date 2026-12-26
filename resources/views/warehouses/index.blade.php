<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            {{ __('Multi-Warehouse Management') }}
        </h2>
    </x-slot>

    <div class="py-8">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">

            @if (session('success'))
                <div class="p-4 bg-green-100 border border-green-400 text-green-800 rounded">
                    {{ session('success') }}
                </div>
            @endif

            @if ($errors->any())
                <div class="p-4 bg-red-100 border border-red-400 text-red-800 rounded">
                    <ul class="list-disc pl-5">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <!-- Add New Warehouse Form -->
            <div class="p-6 bg-white shadow sm:rounded-lg">
                <h3 class="text-lg font-medium text-gray-900 mb-4">Add New Warehouse</h3>
                <form method="POST" action="{{ route('warehouses.store') }}" class="grid grid-cols-1 md:grid-cols-4 gap-4 items-end">
                    @csrf
                    <div>
                        <x-input-label for="name" :value="__('Warehouse Name')" />
                        <x-text-input id="name" name="name" type="text" class="mt-1 block w-full" placeholder="e.g. South Hub" required />
                    </div>
                    <div>
                        <x-input-label for="code" :value="__('Warehouse Code')" />
                        <x-text-input id="code" name="code" type="text" class="mt-1 block w-full" placeholder="e.g. WH-003" required />
                    </div>
                    <div>
                        <x-input-label for="status" :value="__('Status')" />
                        <select id="status" name="status" class="mt-1 block w-full border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm">
                            <option value="Active">Active</option>
                            <option value="Inactive">Inactive</option>
                        </select>
                    </div>
                    <div>
                        <x-primary-button class="w-full justify-center">
                            {{ __('Create Warehouse') }}
                        </x-primary-button>
                    </div>
                </form>
            </div>

            <!-- Warehouse List & Isolated Stock Table -->
            <div class="p-6 bg-white shadow sm:rounded-lg">
                <h3 class="text-lg font-medium text-gray-900 mb-4">Warehouses & Isolated Inventory Balances</h3>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-4 py-3 text-left font-medium text-gray-600">ID</th>
                                <th class="px-4 py-3 text-left font-medium text-gray-600">Code</th>
                                <th class="px-4 py-3 text-left font-medium text-gray-600">Name</th>
                                <th class="px-4 py-3 text-left font-medium text-gray-600">Status</th>
                                <th class="px-4 py-3 text-left font-medium text-gray-600">Stock Breakdown (Isolated)</th>
                                <th class="px-4 py-3 text-right font-medium text-gray-600">Total Stock on Hand</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200">
                            @forelse ($warehouses as $warehouse)
                                <tr>
                                    <td class="px-4 py-3">{{ $warehouse->id }}</td>
                                    <td class="px-4 py-3 font-mono font-semibold">{{ $warehouse->code }}</td>
                                    <td class="px-4 py-3 font-medium text-gray-900">{{ $warehouse->name }}</td>
                                    <td class="px-4 py-3">
                                        <span class="px-2 py-1 text-xs font-semibold rounded-full {{ $warehouse->status === 'Active' ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-800' }}">
                                            {{ $warehouse->status }}
                                        </span>
                                    </td>
                                    <td class="px-4 py-3">
                                        @foreach ($warehouse->product_balances as $item)
                                            <div>{{ $item['product_name'] }} ({{ $item['sku'] }}): <strong>{{ number_format($item['stock'], 2) }}</strong></div>
                                        @endforeach
                                    </td>
                                    <td class="px-4 py-3 text-right font-bold text-indigo-600">
                                        {{ number_format($warehouse->total_stock, 2) }}
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="px-4 py-4 text-center text-gray-500">No warehouses found.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

        </div>
    </div>
</x-app-layout>