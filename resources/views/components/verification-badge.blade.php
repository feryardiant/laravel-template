@props(['user'])

<flux:tooltip>
    <x-slot:content>
        <x-local-time :date="$user->email_verified_at" default="—" />
    </x-slot:content>

    <flux:badge
        size="sm"
        :color="$user->email_verified_at ? 'lime' : 'zinc'"
        :class="$user->email_verified_at ? 'dark:text-lime-100!' : ''"
    >
        {{ $user->email_verified_at ? __('Verified') : __('Waiting') }}
    </flux:badge>
</flux:tooltip>
