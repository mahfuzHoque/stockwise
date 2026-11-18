<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Edit Budget: {{ $budget->name }}</h2>
    </x-slot>

    <div class="py-8">
        <div class="max-w-3xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white shadow-sm sm:rounded-lg p-6">
                <p class="mb-4 text-sm text-gray-600">Spent so far: <strong>{{ number_format((float) $budget->spent_amount, 2) }}</strong> (changes only when purchase orders are approved or cancelled).</p>
                @include('budgets._form', [
                    'budget' => $budget,
                    'action' => route('budgets.update', $budget),
                    'method' => 'PUT',
                    'submitLabel' => 'Save changes',
                ])
            </div>
        </div>
    </div>
</x-app-layout>
