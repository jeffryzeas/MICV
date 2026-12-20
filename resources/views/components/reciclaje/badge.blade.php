@props(['color' => 'blue'])

@php
    $map = [
        'blue'   => 'bg-blue-100 text-blue-800 ring-blue-600/20',
        'green'  => 'bg-green-100 text-green-800 ring-green-600/20',
        'amber'  => 'bg-amber-100 text-amber-800 ring-amber-600/20',
        'red'    => 'bg-red-100 text-red-800 ring-red-600/20',
        'gray'   => 'bg-gray-100 text-gray-700 ring-gray-500/20',
    ];
    $classes = $map[$color] ?? $map['blue'];
@endphp

<span {{ $attributes->merge(['class' => "inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium ring-1 ring-inset $classes"]) }}>
    {{ $slot }}
</span>
