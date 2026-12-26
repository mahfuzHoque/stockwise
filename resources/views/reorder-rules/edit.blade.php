<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">
                Edit Reorder Rule
            </h2>
            <a href="{{ route('reorder-rules.index') }}" class="text-sm text-gray-600 hover:text-gray-900">
                &larr; All reorder rules
            </a>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-3xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white shadow-sm sm:rounded-lg p-6">
                @include('reorder-rules._form', [
                    'rule' => $rule,
                    'products' => $products,
                    'warehouses' => $warehouses,
                    'action' => route('reorder-rules.update', $rule),
                    'method' => 'PUT',
                    'submitLabel' => 'Save changes',
                ])
            </div>
        </div>
    </div>
</x-app-layout>
