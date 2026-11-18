@if (session('status'))
    <div {{ $attributes->merge(['class' => 'rounded-md bg-green-50 border border-green-200 p-4 text-sm text-green-800']) }} role="status">
        {{ session('status') }}
    </div>
@endif
