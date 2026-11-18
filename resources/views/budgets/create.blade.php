<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">New Budget</h2>
    </x-slot>

    <div class="py-8">
        <div class="max-w-3xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white shadow-sm sm:rounded-lg p-6">
                @include('budgets._form', [
                    'budget' => $budget,
                    'action' => route('budgets.store'),
                    'method' => 'POST',
                    'submitLabel' => 'Create budget',
                ])
            </div>
        </div>
    </div>
</x-app-layout>
