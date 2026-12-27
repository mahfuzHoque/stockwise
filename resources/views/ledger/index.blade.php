<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-xl font-semibold text-gray-800">Inventory ledger</h2>
            @if (auth()->user()->canManageLedger())
                <a href="{{ route('ledger.create') }}"><x-primary-button type="button">Record issue or adjustment</x-primary-button></a>
            @endif
        </div>
    </x-slot>
    <div class="mx-auto max-w-7xl space-y-4 px-4 py-8 text-sm sm:px-6 lg:px-8">
        <p class="text-gray-600">Entries are permanent. A mistake is corrected with a reversing entry.</p>
        <form method="GET" action="{{ route('ledger.index') }}" class="flex flex-wrap items-end gap-3 rounded-lg bg-white p-5 shadow-sm">
            @foreach ([
                'product_id' => ['Product', $products->pluck('name', 'id')],
                'warehouse_id' => ['Warehouse', $warehouses->pluck('name', 'id')],
                'type' => ['Type', collect($types)->mapWithKeys(fn ($type) => [$type => ucfirst(str_replace('_', ' ', $type))])],
                'user_id' => ['User', $users->pluck('name', 'id')],
            ] as $field => [$label, $options])
                <div>
                    <x-input-label :for="$field" :value="$label" />
                    <select id="{{ $field }}" name="{{ $field }}" class="mt-1 rounded-md border-gray-300 text-sm">
                        <option value="">All</option>
                        @foreach ($options as $value => $text)
                            <option value="{{ $value }}" @selected((string) ($filters[$field] ?? '') === (string) $value)>{{ $text }}</option>
                        @endforeach
                    </select>
                </div>
            @endforeach
            @foreach (['date_from' => 'From', 'date_to' => 'To'] as $field => $label)
                <div>
                    <x-input-label :for="$field" :value="$label" />
                    <x-text-input :id="$field" :name="$field" type="date" class="mt-1 text-sm" :value="$filters[$field] ?? ''" />
                </div>
            @endforeach
            <x-primary-button>Filter</x-primary-button>
        </form>
        @if ($stockOnHand !== null)
            <p class="rounded-md bg-white p-4 font-medium shadow-sm">Stock on hand for this product and warehouse: {{ $stockOnHand }}</p>
        @endif
        <div class="overflow-x-auto rounded-lg bg-white shadow-sm">
            <table class="w-full text-left tabular-nums">
                <thead class="bg-gray-50 text-xs uppercase text-gray-600">
                    <tr>
                        @foreach (['Entry', 'Date', 'Type', 'Product', 'Warehouse', 'Location', 'Quantity', 'User'] as $column)
                            <th class="p-3">{{ $column }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody class="divide-y">
                    @forelse ($entries as $entry)
                        <tr>
                            <td class="p-3"><a class="font-medium text-indigo-700 hover:underline" href="{{ route('ledger.show', $entry) }}">#{{ $entry->id }}</a></td>
                            <td class="p-3">{{ $entry->created_at->format('d M Y, H:i') }}</td>
                            <td class="p-3">{{ ucfirst(str_replace('_', ' ', $entry->type)) }}</td>
                            <td class="p-3">{{ $entry->product->name }} ({{ $entry->product->sku }})</td>
                            <td class="p-3">{{ $entry->warehouse->name }}</td>
                            <td class="p-3">{{ $entry->location?->label() ?? '—' }}</td>
                            <td class="p-3 font-semibold {{ $entry->quantity < 0 ? 'text-red-700' : 'text-green-700' }}">{{ sprintf('%+d', $entry->quantity) }}</td>
                            <td class="p-3">{{ $entry->user?->name ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="p-8 text-center text-gray-600">No ledger entries match.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $entries->links() }}
    </div>
</x-app-layout>
