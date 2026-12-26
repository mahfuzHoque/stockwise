<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            {{ __('Audit Log') }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">

            {{-- Filters --}}
            <form method="GET" action="{{ route('audit.index') }}"
                  class="bg-white shadow sm:rounded-lg p-4 grid grid-cols-1 md:grid-cols-6 gap-4 items-end">
                <div>
                    <x-input-label for="user" value="User" />
                    <x-text-input id="user" name="user" class="block mt-1 w-full" :value="request('user')" />
                </div>
                <div>
                    <x-input-label for="document" value="Document" />
                    <x-text-input id="document" name="document" class="block mt-1 w-full" :value="request('document')" />
                </div>
                <div>
                    <x-input-label for="module" value="Module" />
                    <select id="module" name="module" class="block mt-1 w-full border-gray-300 rounded-md shadow-sm">
                        <option value="">All</option>
                        @foreach ($modules as $m)
                            <option value="{{ $m }}" @selected(request('module') === $m)>{{ $m }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <x-input-label for="from" value="From" />
                    <x-text-input id="from" type="date" name="from" class="block mt-1 w-full" :value="request('from')" />
                </div>
                <div>
                    <x-input-label for="to" value="To" />
                    <x-text-input id="to" type="date" name="to" class="block mt-1 w-full" :value="request('to')" />
                </div>
                <div class="flex gap-2">
                    <x-primary-button>Search</x-primary-button>
                    <a href="{{ route('audit.index') }}" class="inline-flex items-center px-4 py-2 text-sm text-gray-600 underline">Reset</a>
                </div>
            </form>

            {{-- Results --}}
            <div class="bg-white shadow sm:rounded-lg overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50 text-left text-xs font-medium text-gray-500 uppercase">
                        <tr>
                            <th class="px-4 py-3">When</th>
                            <th class="px-4 py-3">User</th>
                            <th class="px-4 py-3">Module</th>
                            <th class="px-4 py-3">Action</th>
                            <th class="px-4 py-3">Document</th>
                            <th class="px-4 py-3">Description</th>
                            <th class="px-4 py-3">Changes</th>  
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($logs as $log)
                            <tr class="align-top">
                                <td class="px-4 py-3 whitespace-nowrap">{{ $log->created_at->format('Y-m-d H:i:s') }}</td>
                                <td class="px-4 py-3">{{ $log->user_name ?? 'System' }}</td>
                                <td class="px-4 py-3">{{ $log->module }}</td>
                                <td class="px-4 py-3">{{ $log->action }}</td>
                                <td class="px-4 py-3">{{ $log->document_ref ?? '-' }}</td>
                                <td class="px-4 py-3">{{ $log->description ?? '-' }}</td>
                                
                                
                                
                                <td class="px-4 py-3 text-xs">
                                    @php
                                        $old = $log->old_values ?? [];
                                        $new = $log->new_values ?? [];
                                        $keys = array_unique(array_merge(array_keys($old), array_keys($new)));
                                        $fmt = fn ($v) => is_bool($v) ? ($v ? 'yes' : 'no') : (is_scalar($v) ? $v : ($v === null ? '-' : json_encode($v)));
                                    @endphp
                                    @forelse ($keys as $k)
                                        <div>
                                            <span class="text-gray-500">{{ str_replace('_', ' ', $k) }}:</span>
                                            @if (array_key_exists($k, $old) && array_key_exists($k, $new))
                                                {{ $fmt($old[$k]) }} &rarr; <span class="font-medium">{{ $fmt($new[$k]) }}</span>
                                            @elseif (array_key_exists($k, $new))
                                                <span class="font-medium">{{ $fmt($new[$k]) }}</span>
                                            @else
                                                {{ $fmt($old[$k]) }}
                                            @endif
                                        </div>
                                    @empty
                                        -
                                    @endforelse
                                </td>




                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="px-4 py-6 text-center text-gray-500">No audit entries found.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            {{ $logs->links() }}
        </div>
    </div>
</x-app-layout>