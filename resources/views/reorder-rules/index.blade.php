<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">
                Reorder Rules (Minimum Stock Levels)
            </h2>
            <div class="flex items-center gap-2">
                <a href="{{ route('reorder-planning.index') }}">
                    <x-secondary-button type="button">Reorder planning</x-secondary-button>
                </a>
                <a href="{{ route('alerts.index') }}">
                    <x-secondary-button type="button">Back to alerts</x-secondary-button>
                </a>
                @if (auth()->user()->canManageAlerts())
                    <a href="{{ route('reorder-rules.create') }}">
                        <x-primary-button type="button">New reorder rule</x-primary-button>
                    </a>
                @endif
            </div>
        </div>
    </x-slot>

    @php($canManage = auth()->user()->canManageAlerts())

    <div class="py-8">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-4">
            <x-flash-status />

            <div class="bg-white shadow-sm sm:rounded-lg overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                        <tr>
                            <th class="px-4 py-3">Product</th>
                            <th class="px-4 py-3">Warehouse</th>
                            <th class="px-4 py-3 text-right">Minimum Level</th>
                            <th class="px-4 py-3 text-right">Maximum Level</th>
                            <th class="px-4 py-3 text-right">Current Available</th>
                            <th class="px-4 py-3">Health</th>
                            @if ($canManage)<th class="px-4 py-3"></th>@endif
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($rules as $rule)
                            @php($available = $availableByPair["{$rule->product_id}:{$rule->warehouse_id}"] ?? 0.0)
                            @php($isBreached = $available < $rule->min_level)
                            <tr>
                                <td class="px-4 py-3 font-medium text-gray-900">
                                    {{ $rule->product->sku }} &ndash; {{ $rule->product->name }}
                                </td>
                                <td class="px-4 py-3">{{ $rule->warehouse->code }} &ndash; {{ $rule->warehouse->name }}</td>
                                <td class="px-4 py-3 text-right">{{ $rule->min_level }}</td>
                                <td class="px-4 py-3 text-right">{{ $rule->max_level ?? 'Not set' }}</td>
                                <td class="px-4 py-3 text-right font-semibold {{ $isBreached ? 'text-red-600' : 'text-green-700' }}">
                                    {{ rtrim(rtrim(number_format($available, 4, '.', ','), '0'), '.') }}
                                </td>
                                <td class="px-4 py-3">
                                    <span class="inline-flex rounded-full px-2 py-0.5 text-xs font-semibold {{ $isBreached ? 'bg-red-100 text-red-800' : 'bg-green-100 text-green-800' }}">
                                        {{ $isBreached ? 'Below Minimum' : 'Healthy' }}
                                    </span>
                                </td>
                                @if ($canManage)
                                    <td class="px-4 py-3 text-right whitespace-nowrap">
                                        <a href="{{ route('reorder-rules.edit', $rule) }}" class="text-indigo-600 hover:text-indigo-900">Edit</a>
                                        <form method="POST" action="{{ route('reorder-rules.destroy', $rule) }}" class="inline" onsubmit="return confirm('Remove this reorder rule?')">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="ms-3 text-red-600 hover:text-red-800">Remove</button>
                                        </form>
                                    </td>
                                @endif
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ $canManage ? 7 : 6 }}" class="px-4 py-8 text-center text-gray-500">No reorder rules configured yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            {{ $rules->links() }}
        </div>
    </div>
</x-app-layout>
