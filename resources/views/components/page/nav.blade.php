@props([
    'heading' => '',
    'subheading' => '',
    'width' => 'max-w-lg',
])

@php
    $headerClass = Flux::classes('flex flex-col gap-4 @5xl/main:flex-row @5xl/main:items-start @5xl/main:justify-between')
        ->add($attributes->get('header:class'));

    $actionsAttributes = ($actions ?? null) instanceof \Illuminate\View\ComponentSlot
        ? $actions->attributes
        : new \Illuminate\View\ComponentAttributeBag;

    $navAttributes = ($nav ?? null) instanceof \Illuminate\View\ComponentSlot
        ? $nav->attributes
        : new \Illuminate\View\ComponentAttributeBag;
@endphp

<div class="flex items-start max-md:flex-col gap-8">
    <aside class="pb-4 w-full sm:w-1/6 md:w-3xs md:sticky md:top-6 md:max-h-[calc(100dvh-3rem)] md:overflow-y-auto">
        <flux:navlist {{ $navAttributes }}>{{ $nav ?? '' }}</flux:navlist>
    </aside>

    <flux:separator class="sm:hidden" />

    <div class="@container/main flex-1 self-stretch">
        <header class="{{ $headerClass }}">
            <div class="min-w-0 flex-1">
                <flux:heading level="2">{{ $heading }}</flux:heading>
                <flux:subheading>{{ $subheading }}</flux:subheading>
            </div>

            <div {{ $actionsAttributes->class('flex min-w-0 flex-wrap @5xl/main:shrink-0 gap-3') }}>{{ $actions ?? '' }}</div>
        </header>

        <div class="mt-5 w-full {{ $width }}">
            {{ $slot }}
        </div>
    </div>
</div>
