<x-app-layout>
    <x-slot name="header">
        <h2 class="text-xl font-semibold text-gray-800">Purchase orders</h2>
    </x-slot>
    <div class="mx-auto max-w-3xl px-4 py-8">
        <div class="space-y-3 rounded-lg bg-white p-6 text-sm text-gray-700 shadow-sm">
            @if ($ledgerPending ?? false)
                <p>Receiving is unavailable until inventory ledger and alert setup is complete.</p>
            @else
                <p>Purchase orders are unavailable until the purchase order migration is complete.</p>
            @endif
            <p>Contact your administrator to arrange the database update.</p>
            <a href="{{ route('dashboard') }}" class="inline-block font-medium text-indigo-700 hover:underline">Back to dashboard</a>
        </div>
    </div>
</x-app-layout>
