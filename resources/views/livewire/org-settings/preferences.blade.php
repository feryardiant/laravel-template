<x-page :heading="__('Organization settings')" :subheading="__('Manage your organization settings')">
    <x-org-settings.layout :heading="__('Preferences')" :subheading="__('Manage your appearance and localization preferences')">
        <form wire:submit="save" class="my-6 flex flex-col gap-8">
            <section class="flex flex-col gap-3">
                <div>
                    <flux:heading id="appearance-heading" size="lg">{{ __('Appearance') }}</flux:heading>
                    <flux:subheading id="appearance-description">{{ __('Update the appearance settings for your account') }}</flux:subheading>
                </div>

                <flux:radio.group
                    wire:model.live="appearance"
                    variant="segmented"
                    aria-labelledby="appearance-heading"
                    aria-describedby="appearance-description"
                >
                    <flux:radio value="light" icon="sun">{{ __('Light') }}</flux:radio>
                    <flux:radio value="dark" icon="moon">{{ __('Dark') }}</flux:radio>
                    <flux:radio value="system" icon="computer-desktop">{{ __('System') }}</flux:radio>
                </flux:radio.group>
            </section>

            <section class="flex flex-col gap-3">
                <div>
                    <flux:heading id="locale-heading" size="lg">{{ __('Locale') }}</flux:heading>
                    <flux:subheading id="locale-description">{{ __('Choose your preferred language') }}</flux:subheading>
                </div>

                <flux:radio.group
                    wire:model.live="locale"
                    variant="segmented"
                    aria-labelledby="locale-heading"
                    aria-describedby="locale-description"
                >
                    @foreach ($locales as $option)
                        <flux:radio :value="$option->value">{{ $option->label() }}</flux:radio>
                    @endforeach
                </flux:radio.group>
            </section>

            <section class="flex flex-col gap-3">
                <div>
                    <flux:heading id="timezone-heading" size="lg">{{ __('Timezone') }}</flux:heading>
                    <flux:subheading id="timezone-description">{{ __('Choose your local timezone') }}</flux:subheading>
                </div>

                <flux:select
                    wire:model.live="timezone"
                    aria-labelledby="timezone-heading"
                    aria-describedby="timezone-description timezone-error"
                >
                    @foreach ($timezones as $timezone)
                        <option value="{{ $timezone }}">{{ $timezone }}</option>
                    @endforeach
                </flux:select>

                <flux:error id="timezone-error" name="timezone" />
            </section>

            <div class="flex items-center gap-4">
                <flux:button variant="primary" type="submit" :disabled="! $hasChanges">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </x-org-settings.layout>
</x-page>
