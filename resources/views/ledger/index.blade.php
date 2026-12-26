<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            {{ __('Inventory Ledger (Immutable Audit Trail)') }}
        </h2>
    </x-slot>

    <div class="py-8">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">

            @if (session('success'))
                <div class="p-4 bg-green-100 border border-green-400 text-green-800 rounded">
                    {{ session('success') }}
                </div>
            @endif

            @if (session('immutability_blocked'))
                <div class="p-4 bg-amber-100 border border-amber-500 text-amber-900 rounded font-medium">
                    {{ session('immutability_blocked') }}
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

            <!-- Post New Ledger Transaction -->
            <div class="p-6 bg-white shadow sm:rounded-lg">
                <h3 class="text-lg font-medium text-gray-900 mb-4">Record Stock Transaction</h3>
                <form method="POST" action="{{ route('ledger.store') }}" class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    @csrf
                    <div>
                        <x-input-label for="warehouse_id" :value="__('Warehouse')" />
                        <select id="warehouse_id" name="warehouse_id" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm" required>
                            @foreach ($warehouses as $wh)
                                <option value="{{ $wh->id }}">{{ $wh->code }} - {{ $wh->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <x-input-label for="product_id" :value="__('Product')" />
                        <select id="product_id" name="product_id" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm" required>
                            @foreach ($products as $product)
                                <option value="{{ $product->id }}">{{ $product->name }} ({{ $product->sku ?? 'ID:'.$product->id }})</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <x-input-label for="type" :value="__('Transaction Type')" />
                        <select id="type" name="type" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm" required>
                            <option value="Receipt">Receipt (+ Inbound)</option>
                            <option value="Issue">Issue (- Outbound)</option>
                            <option value="Adjustment">Adjustment (+/-)</option>
                        </select>
                    </div>

                    <div>
                        <x-input-label for="quantity" :value="__('Quantity')" />
                        <x-text-input id="quantity" name="quantity" type="number" step="0.01" class="mt-1 block w-full" placeholder="e.g. 50" required />
                    </div>

                    <div>
                        <x-input-label for="reference_document" :value="__('Reference Document (Optional)')" />
                        <x-text-input id="reference_document" name="reference_document" type="text" class="mt-1 block w-full" placeholder="e.g. PO-2026-001" />
                    </div>

                    <div>
                        <x-input-label for="notes" :value="__('Notes (Optional)')" />
                        <x-text-input id="notes" name="notes" type="text" class="mt-1 block w-full" placeholder="Audit remark..." />
                    </div>

                    <div class="md:col-span-3 flex justify-end">
                        <x-primary-button>
                            {{ __('Post Ledger Entry') }}
                        </x-primary-button>
                    </div>
                </form>
            </div>

            <!-- Immutable Ledger History Table -->
            <div class="p-6 bg-white shadow sm:rounded-lg">
                <h3 class="text-lg font-medium text-gray-900 mb-4">Stock Ledger Entries (Append-Only Audit Log)</h3>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-4 py-3 text-left font-medium text-gray-600">Entry ID</th>
                                <th class="px-4 py-3 text-left font-medium text-gray-600">Warehouse</th>
                                <th class="px-4 py-3 text-left font-medium text-gray-600">Product ID</th>
                                <th class="px-4 py-3 text-left font-medium text-gray-600">Type</th>
                                <th class="px-4 py-3 text-right font-medium text-gray-600">Quantity</th>
                                <th class="px-4 py-3 text-left font-medium text-gray-600">Ref Doc</th>
                                <th class="px-4 py-3 text-left font-medium text-gray-600">Timestamp</th>
                                <th class="px-4 py-3 text-center font-medium text-gray-600">Immutability Check</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200">
                            @forelse ($entries as $entry)
                                <tr>
                                    <td class="px-4 py-3 font-mono">#{{ $entry->id }}</td>
                                    <td class="px-4 py-3">WH #{{ $entry->warehouse_id }}</td>
                                    <td class="px-4 py-3">Product #{{ $entry->product_id }}</td>
                                    <td class="px-4 py-3">
                                        <span class="px-2 py-1 text-xs font-semibold rounded-full {{ $entry->quantity >= 0 ? 'bg-blue-100 text-blue-800' : 'bg-red-100 text-red-800' }}">
                                            {{ $entry->type }}
                                        </span>
                                    </td>
                                    <td class="px-4 py-3 text-right font-mono font-bold {{ $entry->quantity >= 0 ? 'text-green-700' : 'text-red-700' }}">
                                        {{ $entry->quantity > 0 ? '+' : '' }}{{ number_format($entry->quantity, 2) }}
                                    </td>
                                    <td class="px-4 py-3 text-gray-600">{{ $entry->reference_document ?? '-' }}</td>
                                    <td class="px-4 py-3 text-gray-500">{{ $entry->created_at }}</td>
                                    <td class="px-4 py-3 text-center">
                                        <form method="POST" action="{{ route('ledger.attemptUpdate', $entry->id) }}">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit" class="text-xs px-2 py-1 bg-gray-200 hover:bg-red-200 text-gray-800 rounded">
                                                Test Tamper
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="8" class="px-4 py-4 text-center text-gray-500">No ledger entries recorded yet.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

        </div>
    </div>
</x-app-layout>