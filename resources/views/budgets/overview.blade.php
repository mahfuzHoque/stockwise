<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">Budget Overview</h2>
            <a href="{{ route('budgets.index') }}" class="text-sm text-gray-600 hover:text-gray-900">Manage budgets &rarr;</a>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                <div class="bg-white shadow-sm sm:rounded-lg p-5">
                    <div class="text-sm text-gray-500">Total limit</div>
                    <div class="mt-1 text-2xl font-semibold text-gray-900">{{ number_format((float) $total_limit, 2) }}</div>
                </div>
                <div class="bg-white shadow-sm sm:rounded-lg p-5">
                    <div class="text-sm text-gray-500">Total spent</div>
                    <div class="mt-1 text-2xl font-semibold text-gray-900">{{ number_format((float) $total_spent, 2) }}</div>
                </div>
                <div class="bg-white shadow-sm sm:rounded-lg p-5">
                    <div class="text-sm text-gray-500">Total remaining</div>
                    <div class="mt-1 text-2xl font-semibold {{ (float) $total_remaining < 0 ? 'text-red-600' : 'text-green-700' }}">{{ number_format((float) $total_remaining, 2) }}</div>
                </div>
            </div>

            <div class="bg-white shadow-sm sm:rounded-lg overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                        <tr>
                            <th class="px-4 py-3">Budget</th>
                            <th class="px-4 py-3">Scope</th>
                            <th class="px-4 py-3">Period</th>
                            <th class="px-4 py-3 text-right">Limit</th>
                            <th class="px-4 py-3 text-right">Spent</th>
                            <th class="px-4 py-3 text-right">Remaining</th>
                            <th class="px-4 py-3 w-48">Used</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($budgets as $budget)
                            @php($pct = min(100, $budget->percent_used))
                            <tr>
                                <td class="px-4 py-3 font-medium text-gray-900">{{ $budget->name }}</td>
                                <td class="px-4 py-3">{{ ucfirst($budget->scope_type) }}: {{ $budget->scope_value }}</td>
                                <td class="px-4 py-3 whitespace-nowrap">{{ $budget->period_start->format('d M Y') }} &ndash; {{ $budget->period_end->format('d M Y') }}</td>
                                <td class="px-4 py-3 text-right">{{ number_format((float) $budget->limit_amount, 2) }}</td>
                                <td class="px-4 py-3 text-right">{{ number_format((float) $budget->spent_amount, 2) }}</td>
                                <td class="px-4 py-3 text-right {{ (float) $budget->remaining_amount < 0 ? 'text-red-600 font-semibold' : '' }}">{{ number_format((float) $budget->remaining_amount, 2) }}</td>
                                <td class="px-4 py-3">
                                    <div class="h-2 w-full rounded bg-gray-200" title="{{ $budget->percent_used }}% used">
                                        <div class="h-2 rounded {{ $budget->percent_used >= 90 ? 'bg-red-500' : ($budget->percent_used >= 70 ? 'bg-yellow-500' : 'bg-green-500') }}" style="width: {{ $pct }}%"></div>
                                    </div>
                                    <div class="mt-1 text-xs text-gray-500">{{ $budget->percent_used }}%</div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="px-4 py-8 text-center text-gray-500">No active budgets.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-app-layout>
