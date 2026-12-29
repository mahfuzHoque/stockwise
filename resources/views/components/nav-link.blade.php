@props(['active'])

@php
$classes = ($active ?? false)
            ? 'block px-4 py-1.5 border-l-4 border-indigo-400 text-sm font-medium text-indigo-700 bg-indigo-50 focus:outline-none focus:bg-indigo-100'
            : 'block px-4 py-1.5 border-l-4 border-transparent text-sm font-medium text-gray-600 hover:text-gray-800 hover:bg-gray-50 hover:border-gray-300 focus:outline-none focus:text-gray-800 focus:bg-gray-50';
@endphp

<a {{ $attributes->merge(['class' => $classes]) }}>
    {{ $slot }}
</a>
