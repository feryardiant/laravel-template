@props([
    'date' => null,
    'format' => 'd M Y',
    'default' => '-',
    'timezone' => true,
])

@php
    $timezone = $timezone ? auth()->user()?->timezone ?? 'UTC' : null;
    $date = $timezone !== null ? $date?->timezone($timezone) : $date;
@endphp

{{ $date?->translatedFormat($format) ?? $default }}
