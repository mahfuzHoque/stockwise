<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-xl font-semibold text-gray-800">Reorder planning</h2>
            <a href="{{ route('reorder-rules.index') }}"><x-secondary-button type="button">Reorder rules</x-secondary-button></a>
        </div>
    </x-slot>
    <div class="mx-auto max-w-7xl space-y-4 px-4 py-8 text-sm sm:px-6 lg:px-8">
        @if ($errors->any())
            <p role="alert" class="rounded-md bg-red-50 p-4 text-red-800">{{ $errors->first() }}</p>
        @endif
        <p class="text-gray-600">Suggested quantity = maximum level + usage during the supplier's lead time − available − incoming. Average usage covers the last {{ config('reorder.usage_days') }} days.</p>
        @if ($unplannedRules > 0)
            <p class="rounded-md bg-amber-50 p-4 text-amber-800">{{ $unplannedRules }} reorder {{ Str::plural('rule', $unplannedRules) }} without a maximum level cannot be planned. Set one on the <a class="font-medium underline" href="{{ route('reorder-rules.index') }}">reorder rules page</a>.</p>
        @endif
        <div class="overflow-x-auto rounded-lg bg-white shadow-sm">
            <table class="w-full text-right tabular-nums">
                <thead class="bg-gray-50 text-xs uppercase text-gray-600">
                    <tr>
                        <th class="p-3 text-left">Product</th>
                        <th class="p-3 text-left">Warehouse</th>
                        <th class="p-3">Available</th>
                        <th class="p-3">Incoming</th>
                        <th class="p-3">Min</th>
                        <th class="p-3">Max</th>
                        <th class="p-3">Used per day</th>
                        <th class="p-3 text-left">Suggested order</th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                    @forelse ($suggestions as $plan)
                        <tr>
                            <td class="p-3 text-left font-medium">{{ $plan['rule']->product->name }} ({{ $plan['rule']->product->sku }})</td>
                            <td class="p-3 text-left">{{ $plan['rule']->warehouse->name }}</td>
                            <td class="p-3">{{ $plan['available'] }}</td>
                            <td class="p-3">{{ $plan['incoming'] }}</td>
                            <td class="p-3">{{ $plan['rule']->min_level }}</td>
                            <td class="p-3">{{ $plan['rule']->max_level }}</td>
                            <td class="p-3">{{ number_format($plan['daily_usage'], 2) }}</td>
                            <td class="p-3 text-left">
                                @if ($plan['options']->isEmpty())
                                    <span class="text-amber-700">Link an active supplier to this product first.</span>
                                @elseif (auth()->user()->canManagePurchaseOrders())
                                    <form method="POST" action="{{ route('reorder-planning.store', $plan['rule']) }}" class="flex flex-wrap items-center gap-2">
                                        @csrf
                                        <select name="supplier_id" aria-label="Supplier for {{ $plan['rule']->product->sku }}" class="rounded-md border-gray-300 text-sm">
                                            @foreach ($plan['options'] as $option)
                                                <option value="{{ $option['supplier']->id }}">{{ $option['quantity'] }} from {{ $option['supplier']->name }} · {{ $option['supplier']->lead_time_days }} days · {{ $option['supplier']->pivot->agreed_price }} each</option>
                                            @endforeach
                                        </select>
                                        <x-primary-button>Create draft PO</x-primary-button>
                                    </form>
                                @else
                                    {{ $plan['options'][0]['quantity'] }} from {{ $plan['options'][0]['supplier']->name }}
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="p-8 text-center text-gray-600">Nothing needs reordering.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-app-layout>
