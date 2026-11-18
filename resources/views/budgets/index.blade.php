<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">Budgets</h2>
            <div class="flex items-center gap-2">
                <a href="{{ route('budgets.overview') }}"><x-secondary-button>Overview</x-secondary-button></a>
                <a href="{{ route('approval-thresholds.index') }}"><x-secondary-button>Approval thresholds</x-secondary-button></a>
                @if (auth()->user()->canManageBudgets())
                    <a href="{{ route('budgets.create') }}"><x-primary-button type="button">New budget</x-primary-button></a>
                @endif
            </div>
        </div>
    </x-slot>

    @php($canManage = auth()->user()->canManageBudgets())

    <div class="py-8">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-4">
            <x-flash-status />

            <form method="GET" action="{{ route('budgets.index') }}" class="flex items-center gap-2">
                <select name="status" class="border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm">
                    <option value="">All statuses</option>
                    <option value="active" @selected($status === 'active')>Active</option>
                    <option value="inactive" @selected($status === 'inactive')>Inactive</option>
                </select>
                <x-primary-button>Filter</x-primary-button>
            </form>

            <div class="bg-white shadow-sm sm:rounded-lg overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                        <tr>
                            <th class="px-4 py-3">Name</th>
                            <th class="px-4 py-3">Scope</th>
                            <th class="px-4 py-3">Period</th>
                            <th class="px-4 py-3 text-right">Limit</th>
                            <th class="px-4 py-3 text-right">Spent</th>
                            <th class="px-4 py-3 text-right">Remaining</th>
                            <th class="px-4 py-3">Status</th>
                            @if ($canManage)<th class="px-4 py-3"></th>@endif
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($budgets as $budget)
                            <tr>
                                <td class="px-4 py-3 font-medium text-gray-900">{{ $budget->name }}</td>
                                <td class="px-4 py-3">{{ ucfirst($budget->scope_type) }}: {{ $budget->scope_value }}</td>
                                <td class="px-4 py-3 whitespace-nowrap">{{ $budget->period_start->format('d M Y') }} &ndash; {{ $budget->period_end->format('d M Y') }}</td>
                                <td class="px-4 py-3 text-right">{{ number_format((float) $budget->limit_amount, 2) }}</td>
                                <td class="px-4 py-3 text-right">{{ number_format((float) $budget->spent_amount, 2) }}</td>
                                <td class="px-4 py-3 text-right {{ (float) $budget->remaining_amount < 0 ? 'text-red-600 font-semibold' : '' }}">{{ number_format((float) $budget->remaining_amount, 2) }}</td>
                                <td class="px-4 py-3">
                                    <span class="inline-flex rounded-full px-2 py-0.5 text-xs font-semibold {{ $budget->isActive() ? 'bg-green-100 text-green-800' : 'bg-gray-200 text-gray-700' }}">{{ ucfirst($budget->status) }}</span>
                                </td>
                                @if ($canManage)
                                    <td class="px-4 py-3 text-right whitespace-nowrap">
                                        <a href="{{ route('budgets.edit', $budget) }}" class="text-indigo-600 hover:text-indigo-900">Edit</a>
                                        @if ($budget->isActive())
                                            <form method="POST" action="{{ route('budgets.deactivate', $budget) }}" class="inline" onsubmit="return confirm('Deactivate this budget? POs for this scope will be blocked or escalated.')">
                                                @csrf @method('PATCH')
                                                <button type="submit" class="ms-3 text-red-600 hover:text-red-800">Deactivate</button>
                                            </form>
                                        @else
                                            <form method="POST" action="{{ route('budgets.activate', $budget) }}" class="inline">
                                                @csrf @method('PATCH')
                                                <button type="submit" class="ms-3 text-green-700 hover:text-green-900">Activate</button>
                                            </form>
                                        @endif
                                    </td>
                                @endif
                            </tr>
                        @empty
                            <tr><td colspan="8" class="px-4 py-8 text-center text-gray-500">No budgets found.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            {{ $budgets->links() }}
        </div>
    </div>
</x-app-layout>
