<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">Approval Thresholds</h2>
            <a href="{{ route('budgets.index') }}" class="text-sm text-gray-600 hover:text-gray-900">&larr; Budgets</a>
        </div>
    </x-slot>

    @php($canManage = auth()->user()->canManageBudgets())

    <div class="py-8">
        <div class="max-w-3xl mx-auto sm:px-6 lg:px-8 space-y-6">
            <x-flash-status />

            <p class="text-sm text-gray-600">A purchase order whose total is <strong>at or above</strong> a minimum amount needs the role shown. If several tiers match, the highest one applies.</p>

            <div class="bg-white shadow-sm sm:rounded-lg overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                        <tr>
                            <th class="px-4 py-3 text-right">Minimum amount</th>
                            <th class="px-4 py-3">Required role</th>
                            @if ($canManage)<th class="px-4 py-3"></th>@endif
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($thresholds as $threshold)
                            <tr>
                                <td class="px-4 py-3 text-right font-medium text-gray-900">{{ number_format((float) $threshold->min_amount, 2) }}</td>
                                <td class="px-4 py-3">{{ $threshold->roleLabel() }}</td>
                                @if ($canManage)
                                    <td class="px-4 py-3 text-right whitespace-nowrap">
                                        <a href="{{ route('approval-thresholds.edit', $threshold) }}" class="text-indigo-600 hover:text-indigo-900">Edit</a>
                                        <form method="POST" action="{{ route('approval-thresholds.destroy', $threshold) }}" class="inline" onsubmit="return confirm('Remove this threshold?')">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="ms-3 text-red-600 hover:text-red-800">Remove</button>
                                        </form>
                                    </td>
                                @endif
                            </tr>
                        @empty
                            <tr><td colspan="3" class="px-4 py-8 text-center text-gray-500">No thresholds configured.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($canManage)
                <form method="POST" action="{{ route('approval-thresholds.store') }}" class="bg-white shadow-sm sm:rounded-lg p-6 flex flex-wrap items-end gap-4">
                    @csrf
                    <div>
                        <x-input-label for="min_amount" value="Minimum amount" />
                        <x-text-input id="min_amount" name="min_amount" type="number" step="0.01" min="0" class="mt-1 block w-44" :value="old('min_amount')" required />
                        <x-input-error :messages="$errors->get('min_amount')" class="mt-2" />
                    </div>
                    <div>
                        <x-input-label for="required_role" value="Required role" />
                        <select id="required_role" name="required_role" required class="mt-1 block w-56 border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm">
                            @foreach (\App\Models\Procurement\ApprovalThreshold::ROLES as $value => $label)
                                <option value="{{ $value }}" @selected(old('required_role') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <x-input-error :messages="$errors->get('required_role')" class="mt-2" />
                    </div>
                    <x-primary-button>Add threshold</x-primary-button>
                </form>
            @endif
        </div>
    </div>
</x-app-layout>
