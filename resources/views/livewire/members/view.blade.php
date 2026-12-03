<x-page>
    <x-slot:leading>
        <flux:avatar :name="$person->name" :src="$person->photo_url" size="lg" />
    </x-slot:leading>

    <x-slot:heading>
        {{ $person->name }}
        @if ($role !== null)
            <flux:badge :color="$role->badgeColor()">{{ $role->label() }}</flux:badge>
        @endif
    </x-slot:heading>

    <x-slot:subheading>
        <flux:subheading class="flex flex-wrap items-center gap-2">
            <span><x-local-time :date="$joinedAt" :timezone="! $joinedDateOnly" /></span>

            @if ($person->user !== null)
                <span>|</span>
                <span>{{ $person->user->email }}</span>
                <x-verification-badge :user="$person->user" />
            @else
                <span>|</span>
                <span>{{ __('No login credential') }}</span>
            @endif
        </flux:subheading>
    </x-slot:subheading>

    <x-slot:actions>
        @if ($canManage)
            <div class="flex items-center gap-2">
                <flux:button variant="primary" icon="pencil-square" wire:click="openEdit">
                    {{ __('Edit member') }}
                </flux:button>

                @if ($role?->isMember() || $role?->isAdmin() || $canRemove)
                    <flux:dropdown align="end">
                        <flux:button
                            icon="ellipsis-horizontal"
                            square
                            :aria-label="__('Actions for :name', ['name' => $person->name])"
                        />

                        <flux:menu>
                            @if ($role?->isMember())
                                <flux:menu.item icon="arrow-up-circle" wire:click="confirmPromote">
                                    {{ __('Promote admin') }}
                                </flux:menu.item>
                            @elseif ($role?->isAdmin())
                                <flux:menu.item icon="arrow-down-circle" wire:click="confirmDemote">
                                    {{ __('Demote admin') }}
                                </flux:menu.item>
                            @endif

                            @if (($role?->isMember() || $role?->isAdmin()) && $canRemove)
                                <flux:menu.separator />
                            @endif

                            @if ($canRemove)
                                <flux:menu.item variant="danger" icon="trash" wire:click="confirmDelete">
                                    {{ __('Remove member') }}
                                </flux:menu.item>
                            @endif
                        </flux:menu>
                    </flux:dropdown>
                @endif
            </div>
        @endif
    </x-slot:actions>

    <div class="flex flex-col gap-6 md:flex-row">
        <div class="flex flex-col gap-4 w-full md:w-5/8">
            {{--  --}}
        </div>

        <div class="flex flex-col gap-4 w-full md:w-3/8">
            <flux:card class="max-w-lg">
                <flux:card.body class="flex flex-col gap-4">
                    <div>
                        <flux:text>{{ __('Name') }}</flux:text>
                        <flux:heading>{{ $person->name }}</flux:heading>
                    </div>

                    <div>
                        <flux:text>{{ __('Email') }}</flux:text>
                        <flux:heading>{{ $person->user?->email ?? __('No login credential') }}</flux:heading>
                    </div>

                    <div>
                        <flux:text>{{ __('Contact email') }}</flux:text>
                        <flux:heading class="break-words">{{ $person->contact_email ?: '—' }}</flux:heading>
                    </div>

                    <div>
                        <flux:text>{{ __('Contact phone') }}</flux:text>
                        <flux:heading class="break-words">{{ $person->contact_phone ?? '—' }}</flux:heading>
                    </div>

                    <div>
                        <flux:text>{{ __('Role') }}</flux:text>
                        <flux:heading>{{ $role?->label() ?? '—' }}</flux:heading>
                    </div>

                    @if (\App\Enums\Feature::ContactGender->enabled($organization))
                        <div>
                            <flux:text>{{ __('Gender') }}</flux:text>
                            <flux:heading>{{ $person->gender?->label() ?? '—' }}</flux:heading>
                        </div>
                    @endif

                    <div>
                        <flux:text>{{ __('Joined at') }}</flux:text>
                        <flux:heading><x-local-time :date="$joinedAt" :timezone="! $joinedDateOnly" /></flux:heading>
                    </div>
                </flux:card.body>
            </flux:card>

            @php($address = $person->addresses->first())

            @if ($address !== null)
                <x-address-summary :address="$address" />
            @endif

            <x-relationship-history :periods="$this->history" />
        </div>
    </div>

    @if ($canManage)
        <livewire:members.partials.role-modal />
        <livewire:members.form :person="$person" />
    @endif

    @if ($canRemove)
        <livewire:members.partials.remove-member-modal />
    @endif
</x-page>
