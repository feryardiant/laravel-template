@php
    $filtersAttributes = ($filters ?? null) instanceof \Illuminate\View\ComponentSlot
        ? $filters->attributes
        : new \Illuminate\View\ComponentAttributeBag;
@endphp

<div x-data="{ filters: false }" class="flex flex-wrap items-center gap-2">
    <flux:button
        class="sm:hidden"
        icon="funnel"
        square
        :aria-label="__('Filters')"
        x-bind:aria-expanded="filters ? 'true' : 'false'"
        x-on:click="filters = ! filters"
    />

    <div
        x-show="filters"
        x-cloak
        {{ $filtersAttributes->class('order-last flex w-full min-w-0 flex-col gap-2 sm:order-none sm:w-auto sm:flex-row sm:flex-wrap sm:items-center sm:flex!') }}
    >
        {{ $filters }}
    </div>

    {{ $slot }}
</div>
