<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">
                {{ __('Batches & Expiry') }}
            </h2>
            @if (auth()->user()->hasRole('admin', 'warehouse_staff'))
                <div class="flex gap-2">
                    <a href="{{ route('allocations.create') }}"
                       class="inline-flex items-center px-4 py-2 bg-gray-800 text-white text-xs font-semibold uppercase tracking-widest rounded-md hover:bg-gray-700">
                        Issue stock
                    </a>
                    <a href="{{ route('batches.create') }}"
                       class="inline-flex items-center px-4 py-2 bg-gray-800 text-white text-xs font-semibold uppercase tracking-widest rounded-md hover:bg-gray-700">
                        Record batch
                    </a>
                </div>
            @endif
        </div>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">

            <x-flash-status />

            {{-- Filters --}}
            <form method="GET" action="{{ route('batches.index') }}"
                  class="bg-white shadow sm:rounded-lg p-4 grid grid-cols-1 md:grid-cols-4 gap-4 items-end">
                <div>
                    <x-input-label for="product_id" value="Product" />
                    <select id="product_id" name="product_id" class="block mt-1 w-full border-gray-300 rounded-md shadow-sm">
                        <option value="">All</option>
                        @foreach ($products as $p)
                            <option value="{{ $p->id }}" @selected(request('product_id') == $p->id)>{{ $p->sku }} - {{ $p->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <x-input-label for="warehouse_id" value="Warehouse" />
                    <select id="warehouse_id" name="warehouse_id" class="block mt-1 w-full border-gray-300 rounded-md shadow-sm">
                        <option value="">All</option>
                        @foreach ($warehouses as $w)
                            <option value="{{ $w->id }}" @selected(request('warehouse_id') == $w->id)>{{ $w->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <x-input-label for="status" value="Status" />
                    <select id="status" name="status" class="block mt-1 w-full border-gray-300 rounded-md shadow-sm">
                        <option value="">All</option>
                        @foreach ($statuses as $s)
                            <option value="{{ $s }}" @selected(request('status') === $s)>{{ ucfirst(str_replace('_', ' ', $s)) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="flex gap-2">
                    <x-primary-button>Filter</x-primary-button>
                    <a href="{{ route('batches.index') }}" class="inline-flex items-center px-4 py-2 text-sm text-gray-600 underline">Reset</a>
                </div>
            </form>

            {{-- Results --}}
            <div class="bg-white shadow sm:rounded-lg overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50 text-left text-xs font-medium text-gray-500 uppercase">
                        <tr>
                            <th class="px-4 py-3">Lot</th>
                            <th class="px-4 py-3">Product</th>
                            <th class="px-4 py-3">Warehouse</th>
                            <th class="px-4 py-3">Received</th>
                            <th class="px-4 py-3">Expiry</th>
                            <th class="px-4 py-3 text-right">Qty received</th>
                            <th class="px-4 py-3 text-right">Remaining</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($batches as $batch)
                            @php
                                $badge = match ($batch->status) {
                                    'active'      => 'bg-green-100 text-green-800',
                                    'near_expiry' => 'bg-yellow-100 text-yellow-800',
                                    'expired'     => 'bg-red-100 text-red-800',
                                    'quarantined' => 'bg-gray-200 text-gray-800',
                                };
                            @endphp
                            <tr>
                                <td class="px-4 py-3 font-medium">{{ $batch->lot_number }}</td>
                                <td class="px-4 py-3">{{ $batch->product->sku }} - {{ $batch->product->name }}</td>
                                <td class="px-4 py-3">{{ $batch->warehouse->name }}</td>
                                <td class="px-4 py-3 whitespace-nowrap">{{ $batch->received_date->format('Y-m-d') }}</td>
                                <td class="px-4 py-3 whitespace-nowrap">{{ $batch->expiry_date?->format('Y-m-d') ?? 'No expiry' }}</td>
                                <td class="px-4 py-3 text-right">{{ rtrim(rtrim($batch->quantity_received, '0'), '.') }}</td>
                                <td class="px-4 py-3 text-right">{{ (float) $batch->quantity_remaining }}</td>
                                <td class="px-4 py-3">
                                    <span class="px-2 py-1 rounded-full text-xs font-medium {{ $badge }}">
                                        {{ ucfirst(str_replace('_', ' ', $batch->status)) }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-right whitespace-nowrap">
                                    @if (auth()->user()->hasRole('admin', 'warehouse_staff'))
                                        @if ($batch->status === 'quarantined')
                                            <form method="POST" action="{{ route('batches.release', $batch) }}" class="inline">
                                                @csrf @method('PATCH')
                                                <button class="text-sm text-indigo-600 hover:underline">Release</button>
                                            </form>
                                        @else
                                            <form method="POST" action="{{ route('batches.quarantine', $batch) }}" class="inline">
                                                @csrf @method('PATCH')
                                                <button class="text-sm text-red-600 hover:underline">Quarantine</button>
                                            </form>
                                        @endif
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9" class="px-4 py-6 text-center text-gray-500">No batches recorded yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            {{ $batches->links() }}
        </div>
    </div>
</x-app-layout>