<x-page :heading="__('Contacts')">
    <x-slot:subheading>
        <flux:subheading>
            {{ $organization === null
                ? __('You are not a member of any organization.')
                : __('Contacts of :organization', ['organization' => $organization->name]) }}
        </flux:subheading>
    </x-slot:subheading>

    <x-slot:actions>
        @if ($canManage)
            <div class="hidden items-center gap-2 sm:flex">
                <flux:button variant="primary" icon="plus" wire:click="createContact">
                    {{ __('Add contact') }}
                </flux:button>

                @if ($canDeleteAny && $selected !== [])
                    <flux:dropdown align="end" class="order-first">
                        <flux:button icon:trailing="chevron-down">
                            {{ __('Action') }}
                        </flux:button>

                        <flux:menu>
                            <flux:menu.item
                                variant="danger"
                                icon="trash"
                                wire:click="confirmDeleteSelected"
                            >
                                {{ __('Delete selected contacts') }}
                            </flux:menu.item>
                        </flux:menu>
                    </flux:dropdown>
                @endif
            </div>

            <flux:dropdown align="end" class="sm:hidden">
                <flux:button
                    icon="ellipsis-horizontal"
                    square
                    :aria-label="__('Actions')"
                />

                <flux:menu>
                    <flux:menu.item icon="plus" wire:click="createContact">
                        {{ __('Add contact') }}
                    </flux:menu.item>

                    @if ($canDeleteAny && $selected !== [])
                        <flux:menu.separator />

                        <flux:menu.item
                            variant="danger"
                            icon="trash"
                            wire:click="confirmDeleteSelected"
                        >
                            {{ __('Delete selected contacts') }}
                        </flux:menu.item>
                    @endif
                </flux:menu>
            </flux:dropdown>
        @endif
    </x-slot:actions>

    @if ($organization === null)
        <flux:card body="divided" class="max-w-lg">
            <flux:card.header>
                <flux:heading>{{ __('No organization') }}</flux:heading>
            </flux:card.header>

            <flux:card.body>
                <flux:text>{{ __('You are not a member of any organization.') }}</flux:text>
            </flux:card.body>
        </flux:card>
    @else
        <x-ui.toolbar>
            <x-slot:filters>
                <x-ui.select
                    wire:model.live="type"
                    :placeholder="__('Type')"
                    :aria-label="__('Filter by type')"
                    clearable
                    class="w-full @2xl/page:w-28 @3xl/page:w-32 @4xl/page:w-36 @5xl/page:w-40"
                >
                    @foreach (\App\Enums\OrganizationRelationshipType::externals() as $typeOption)
                        <x-ui.select.option :value="$typeOption->value">{{ $typeOption->label() }}</x-ui.select.option>
                    @endforeach
                </x-ui.select>

                <x-ui.select
                    wire:model.live="status"
                    :placeholder="__('Status')"
                    :aria-label="__('Filter by status')"
                    clearable
                    class="w-full @2xl/page:w-28 @3xl/page:w-32 @4xl/page:w-36 @5xl/page:w-40"
                >
                    <x-ui.select.option value="active">{{ __('Active') }}</x-ui.select.option>
                    <x-ui.select.option value="scheduled">{{ __('Scheduled') }}</x-ui.select.option>
                    <x-ui.select.option value="expired">{{ __('Expired') }}</x-ui.select.option>
                </x-ui.select>

                <x-ui.select
                    wire:model.live="kind"
                    :placeholder="__('Kind')"
                    :aria-label="__('Filter by kind')"
                    clearable
                    class="w-full @2xl/page:w-28 @3xl/page:w-32 @4xl/page:w-36 @5xl/page:w-40"
                >
                    <x-ui.select.option value="organization">{{ __('Organization') }}</x-ui.select.option>
                    <x-ui.select.option value="individual">{{ __('Individual') }}</x-ui.select.option>
                </x-ui.select>

                <x-ui.date-picker
                    wire:model.live="registeredRange"
                    mode="range"
                    :placeholder="__('Registered between')"
                    :aria-label="__('Registered between')"
                    clearable
                    class="w-full @2xl/page:w-36 @3xl/page:w-40 @4xl/page:w-48 @5xl/page:w-52"
                />
            </x-slot:filters>

            <flux:input
                type="search"
                wire:model.live.debounce.300ms="search"
                icon="magnifying-glass"
                :placeholder="__('Search contacts...')"
                :aria-label="__('Search contacts')"
                class="min-w-0 flex-1 max-w-xs md:ml-auto md:shrink-0 md:grow @2xl/page:basis-44 @3xl/page:basis-48 @4xl/page:basis-60 @5xl/page:basis-64"
            />
        </x-ui.toolbar>

        @php($selectedIds = array_map('intval', $selected))

        <flux:checkbox.group
            wire:key="contacts-{{ $contacts->currentPage() }}-{{ $sortDirection }}-{{ $search }}-{{ $selectionKey }}"
            wire:model.live="selected"
        >
            <flux:table :paginate="$contacts">
                <flux:table.columns>
                    <flux:table.column class="w-5/12">
                        <span class="inline-flex items-center gap-2">
                            @if ($canDeleteAny)
                                <label class="relative -m-1.5 inline-flex shrink-0 cursor-pointer items-center justify-center p-1.5">
                                    <input
                                        type="checkbox"
                                        wire:change="toggleSelectAll"
                                        @checked($allSelected)
                                        x-init="const el = $el; const syncIndeterminate = () => el.indeterminate = $wire.someSelected; syncIndeterminate(); $wire.$watch('someSelected', syncIndeterminate)"
                                        aria-label="{{ __('Select all contacts') }}"
                                        class="peer size-[1.125rem] cursor-pointer appearance-none rounded-[.3rem] border border-zinc-300 bg-white shadow-xs outline-offset-2 checked:border-zinc-800 checked:bg-zinc-800 indeterminate:border-zinc-800 indeterminate:bg-zinc-800 dark:border-white/10 dark:bg-white/10 dark:checked:border-white dark:checked:bg-white dark:indeterminate:border-white dark:indeterminate:bg-white"
                                    />

                                    <svg class="pointer-events-none absolute hidden size-[.6rem] text-white peer-checked:block dark:text-zinc-800" viewBox="0 0 12 10" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                        <path d="M1 5 4.5 8.5 11 1" stroke-linecap="round" stroke-linejoin="round" />
                                    </svg>

                                    <svg class="pointer-events-none absolute hidden h-0.5 w-[.55rem] rounded-full bg-white peer-indeterminate:block dark:bg-zinc-800" viewBox="0 0 10 2" fill="currentColor" aria-hidden="true">
                                        <rect width="10" height="2" rx="1" />
                                    </svg>
                                </label>
                            @endif

                            {{ __('Name') }}
                        </span>
                    </flux:table.column>
                    <flux:table.column class="w-2/12">{{ __('Code') }}</flux:table.column>
                    <flux:table.column class="w-2/12">{{ __('Contact person') }}</flux:table.column>
                    <flux:table.column
                        align="end"
                        class="w-2/12"
                        sortable
                        sorted
                        :direction="$sortDirection"
                        :aria-sort="$sortDirection === 'asc' ? 'ascending' : 'descending'"
                        wire:click="sortByRegisteredAt"
                    >
                        {{ __('Registered at') }}
                    </flux:table.column>
                    <flux:table.column align="center" class="w-1/12">{{ __('Actions') }}</flux:table.column>
                </flux:table.columns>

                <flux:table.rows>
                    @foreach ($contacts as $contact)
                        @php($isSelected = in_array($contact->id, $selectedIds, true))
                        @php($stakeholder = $contact->stakeholder)
                        @php($isOrganization = $contact->is_organization)
                        @php($isTrashed = $stakeholder->trashed())

                        <flux:table.row
                            :key="$contact->id"
                            class="group/row cursor-pointer hover:bg-zinc-100/60 dark:hover:bg-zinc-700/30"
                            x-on:click="if (! window.getSelection()?.toString() && ! $event.target.closest('a, button, input, ui-checkbox, ui-dropdown')) window.Livewire.navigate('{{ route('contacts.view', ['stakeholder' => $stakeholder]) }}')"
                        >
                            <flux:table.cell class="w-5/12">
                                <span class="relative inline-flex items-center gap-2">
                                    <a
                                        href="{{ route('contacts.view', ['stakeholder' => $stakeholder]) }}"
                                        wire:navigate
                                        class="inline-flex items-center gap-2 rounded focus:outline-none focus-visible:ring-2 focus-visible:ring-zinc-400 focus-visible:ring-offset-2 dark:focus-visible:ring-offset-zinc-900"
                                    >
                                        <span
                                            @class([
                                                'relative inline-flex ml-1 size-8 shrink-0 items-center justify-center transition-opacity',
                                                'opacity-0' => $isSelected,
                                                'group-hover/row:opacity-0 group-focus-within/row:opacity-0 [@media(hover:none)]:opacity-0' => ! $isSelected && $canDeleteAny,
                                            ])
                                            aria-hidden="true"
                                        >
                                            <flux:avatar
                                                size="sm"
                                                :name="$stakeholder->name"
                                                :src="$isOrganization ? $stakeholder->logo_url : $stakeholder->photo_url"
                                            />
                                        </span>

                                        {{ $stakeholder->name }}
                                    </a>

                                    <flux:badge size="sm" :color="$contact->type->badgeColor()">
                                        {{ $contact->type->label() }}
                                    </flux:badge>

                                    <flux:badge size="sm" color="zinc">
                                        {{ $isOrganization ? __('Organization') : __('Individual') }}
                                    </flux:badge>

                                    @if ($isTrashed)
                                        <flux:badge size="sm" color="red">{{ __('Deleted') }}</flux:badge>
                                    @endif

                                    @if ($canDeleteAny)
                                        <span
                                            class="absolute left-0 top-1/2 z-10 flex size-10 -translate-y-1/2 items-center justify-center"
                                            x-on:click="if (! $event.target.closest('ui-checkbox')) { $event.stopPropagation(); $el.querySelector('ui-checkbox').click() }"
                                        >
                                            <flux:checkbox
                                                value="{{ $contact->id }}"
                                                :aria-label="__('Select :name', ['name' => $stakeholder->name])"
                                                @class([
                                                    'transition-opacity',
                                                    'pointer-events-none opacity-0 group-hover/row:pointer-events-auto group-hover/row:opacity-100 group-focus-within/row:pointer-events-auto group-focus-within/row:opacity-100 [@media(hover:none)]:pointer-events-auto [@media(hover:none)]:opacity-100' => ! $isSelected,
                                                ])
                                            />
                                        </span>
                                    @endif
                                </span>
                            </flux:table.cell>

                            <flux:table.cell class="w-2/12">
                                {{ $contact->code ?: '—' }}
                            </flux:table.cell>

                            <flux:table.cell class="w-2/12">
                                @if ($isOrganization && ! $isTrashed)
                                    {{ $stakeholder->primaryContact?->name ?? '—' }}
                                @else
                                    <flux:text>—</flux:text>
                                @endif
                            </flux:table.cell>

                            <flux:table.cell align="end" class="w-2/12 whitespace-nowrap">
                                <x-local-time :date="$stakeholder->created_at" />
                            </flux:table.cell>

                            <flux:table.cell align="center" class="w-1/12">
                                <flux:dropdown align="end">
                                    <flux:button
                                        variant="ghost"
                                        size="sm"
                                        square
                                        icon="ellipsis-horizontal"
                                        :disabled="$isSelected"
                                        :aria-label="__('Actions for :name', ['name' => $stakeholder->name])"
                                    />

                                    <flux:menu>
                                        @if ($canManage && ! $isTrashed)
                                            <flux:menu.item
                                                icon="pencil-square"
                                                wire:click="editContact({{ $contact->id }})"
                                            >
                                                {{ __('Edit contact') }}
                                            </flux:menu.item>
                                        @endif

                                        <flux:menu.item
                                            icon="eye"
                                            :href="route('contacts.view', ['stakeholder' => $stakeholder])"
                                            wire:navigate
                                        >
                                            {{ __('View contact') }}
                                        </flux:menu.item>

                                        @if ($canDeleteAny)
                                            <flux:menu.separator />

                                            <flux:menu.item
                                                variant="danger"
                                                icon="trash"
                                                wire:click="confirmDelete({{ $contact->id }})"
                                            >
                                                {{ __('Delete contact') }}
                                            </flux:menu.item>
                                        @endif
                                    </flux:menu>
                                </flux:dropdown>
                            </flux:table.cell>
                        </flux:table.row>
                    @endforeach

                    @if ($contacts->isEmpty())
                        <flux:table.row>
                            <flux:table.cell colspan="5" align="center" class="py-10">
                                {{ __('No contacts match your filters.') }}
                            </flux:table.cell>
                        </flux:table.row>
                    @endif
                </flux:table.rows>
            </flux:table>
        </flux:checkbox.group>
    @endif

    <livewire:contacts.partials.delete-contact-modal />
    <livewire:contacts.partials.delete-contacts-modal />

    <livewire:contacts.form />
</x-page>
