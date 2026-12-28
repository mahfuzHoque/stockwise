<x-app-layout>
    <x-slot name="header">
        <h2 class="text-xl font-semibold text-gray-800">Reports · {{ $data['title'] }}</h2>
    </x-slot>
    <div class="mx-auto max-w-7xl space-y-5 px-4 py-8 text-sm sm:px-6 lg:px-8">
        @if ($errors->any())
            <p role="alert" class="rounded-md bg-red-50 p-4 text-red-800">{{ $errors->first() }}</p>
        @endif

        <nav aria-label="Reports" class="flex flex-wrap gap-2">
            @foreach ($available as $key => $title)
                <a href="{{ route('reports.show', ['report' => $key] + $filters) }}" @if ($key === $report) aria-current="page" @endif
                    class="rounded-md px-4 py-2 font-medium {{ $key === $report ? 'bg-indigo-600 text-white' : 'bg-white text-gray-700 shadow-sm hover:bg-gray-50' }}">{{ $title }}</a>
            @endforeach
        </nav>

        <form method="GET" action="{{ route('reports.show', $report) }}" class="flex flex-wrap items-end gap-4 rounded-lg bg-white p-5 shadow-sm">
            <div>
                <x-input-label for="from" value="From" />
                <x-text-input id="from" name="from" type="date" class="mt-1 text-sm" :value="$filters['from']" required />
            </div>
            <div>
                <x-input-label for="to" value="To" />
                <x-text-input id="to" name="to" type="date" class="mt-1 text-sm" :value="$filters['to']" required />
            </div>
            <div>
                <x-input-label for="warehouse_id" value="Warehouse" />
                <select id="warehouse_id" name="warehouse_id" class="mt-1 rounded-md border-gray-300 text-sm shadow-sm">
                    <option value="">All warehouses</option>
                    @foreach ($warehouses as $warehouse)
                        <option value="{{ $warehouse->id }}" @selected((string) ($filters['warehouse_id'] ?? '') === (string) $warehouse->id)>{{ $warehouse->name }}</option>
                    @endforeach
                </select>
            </div>
            <x-primary-button>Show report</x-primary-button>
            <div class="ms-auto flex gap-4 font-medium text-indigo-700">
                <a class="hover:underline" href="{{ route('reports.export', ['report' => $report, 'format' => 'csv'] + $filters) }}">Download CSV</a>
                <a class="hover:underline" href="{{ route('reports.export', ['report' => $report, 'format' => 'pdf'] + $filters) }}">Download PDF</a>
            </div>
        </form>

        <p class="text-gray-600">{{ $data['about'] }}</p>
        <dl class="flex flex-wrap gap-8 rounded-lg bg-white p-5 shadow-sm">
            @foreach ($data['summary'] as $label => $value)
                <div><dt class="text-gray-500">{{ $label }}</dt><dd class="text-lg font-semibold tabular-nums">{{ $value }}</dd></div>
            @endforeach
        </dl>

        <div class="overflow-x-auto rounded-lg bg-white shadow-sm">
            <table class="w-full text-left tabular-nums">
                <thead class="bg-gray-50 text-xs uppercase text-gray-600">
                    <tr>
                        @foreach ($data['columns'] as $column)
                            <th class="p-3">{{ $column }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody class="divide-y">
                    @forelse (array_slice($data['rows'], 0, $pageRows) as $row)
                        <tr>
                            @foreach ($row as $cell)
                                <td class="p-3">{{ $cell }}</td>
                            @endforeach
                        </tr>
                    @empty
                        <tr><td colspan="{{ count($data['columns']) }}" class="p-8 text-center text-gray-600">Nothing to report for these filters.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if (count($data['rows']) > $pageRows)
            <p class="text-gray-600">Showing the first {{ $pageRows }} of {{ count($data['rows']) }} rows. Download the CSV for all of them.</p>
        @endif
    </div>
</x-app-layout>
