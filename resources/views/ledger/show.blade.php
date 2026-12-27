<x-app-layout>
    <x-slot name="header">
        <h2 class="text-xl font-semibold text-gray-800">Ledger entry #{{ $ledger->id }}</h2>
    </x-slot>
    <div class="mx-auto max-w-3xl space-y-5 px-4 py-8 text-sm sm:px-6">
        @if (session('success'))
            <p role="status" class="rounded-md bg-green-50 p-4 text-green-800">{{ session('success') }}</p>
        @endif
        @if ($errors->any())
            <p role="alert" class="rounded-md bg-red-50 p-4 text-red-800">{{ $errors->first() }}</p>
        @endif
        <dl class="grid gap-5 rounded-lg bg-white p-6 shadow-sm sm:grid-cols-2">
            @foreach ([
                'Type' => ucfirst(str_replace('_', ' ', $ledger->type)),
                'Quantity' => sprintf('%+d', $ledger->quantity),
                'Product' => "{$ledger->product->name} ({$ledger->product->sku})",
                'Warehouse' => $ledger->warehouse->name,
                'Location' => $ledger->location?->label() ?? 'Unassigned',
                'Reference' => trim(ucfirst(str_replace('_', ' ', (string) $ledger->reference_type)).($ledger->reference_id ? " #{$ledger->reference_id}" : '')) ?: '—',
                'Recorded by' => $ledger->user?->name ?? '—',
                'Recorded at' => $ledger->created_at->format('d M Y, H:i'),
                'Stock on hand now' => $stockOnHand,
                'Notes' => $ledger->notes ?? '—',
            ] as $label => $value)
                <div><dt class="text-gray-500">{{ $label }}</dt><dd class="break-words font-medium">{{ $value }}</dd></div>
            @endforeach
        </dl>
        @if ($hasBeenReversed)
            <p class="rounded-md bg-amber-50 p-4 text-amber-800">This entry has already been reversed.</p>
        @elseif ($ledger->reference_type === 'manual_entry' && auth()->user()->canManageLedger())
            <form method="POST" action="{{ route('ledger.reverse', $ledger) }}" class="space-y-3 rounded-lg bg-white p-6 shadow-sm">
                @csrf
                <x-input-label for="notes" value="Why is this entry wrong?" />
                <x-text-input id="notes" name="notes" maxlength="2000" class="w-full text-sm" />
                <x-primary-button>Post reversing entry</x-primary-button>
            </form>
        @endif
        <a class="inline-block font-medium text-indigo-700 hover:underline" href="{{ route('ledger.index') }}">Back to ledger</a>
    </div>
</x-app-layout>
