<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $data['title'] }}</title>
    <style>
        body { font-family: "DejaVu Sans", sans-serif; font-size: 10px; color: #1f2937; }
        h1 { font-size: 18px; margin: 0 0 4px; }
        p { margin: 0 0 8px; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th, td { border: 1px solid #d1d5db; padding: 5px; text-align: left; }
        th { background: #f3f4f6; }
    </style>
</head>
<body>
    <h1>StockWise · {{ $data['title'] }}</h1>
    <p>{{ $filters['from'] }} to {{ $filters['to'] }} · {{ $data['warehouse'] }} · Generated {{ now()->format('Y-m-d H:i') }}</p>
    <p>{{ $data['about'] }}</p>
    <p>
        @foreach ($data['summary'] as $label => $value)
            <strong>{{ $label }}:</strong> {{ $value }}@if (! $loop->last) · @endif
        @endforeach
    </p>
    <table>
        <thead><tr>@foreach ($data['columns'] as $column)<th>{{ $column }}</th>@endforeach</tr></thead>
        <tbody>
            @forelse ($data['rows'] as $row)
                <tr>@foreach ($row as $cell)<td>{{ $cell }}</td>@endforeach</tr>
            @empty
                <tr><td colspan="{{ count($data['columns']) }}">Nothing to report for these filters.</td></tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
