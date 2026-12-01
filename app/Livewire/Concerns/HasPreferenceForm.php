<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

/**
 * Shared form state for editing preferences.
 */
trait HasPreferenceForm
{
    public string $locale = '';

    public string $timezone = '';

    public string $appearance = 'system';

    /**
     * The persisted values, used to enable the save button only when changed.
     *
     * @var array<string, string>
     */
    public array $saved = [];

    /**
     * @param  array<string, mixed>  $preferences
     */
    protected function fillFromPreferences(array $preferences): void
    {
        $this->locale = (string) ($preferences['locale'] ?? config('app.default_locale'));
        $this->timezone = (string) ($preferences['timezone'] ?? config('app.timezone'));
        $this->appearance = (string) ($preferences['appearance'] ?? 'system');

        $this->saved = [
            'locale' => $this->locale,
            'timezone' => $this->timezone,
            'appearance' => $this->appearance,
        ];
    }

    protected function hasChanges(): bool
    {
        return $this->changedPreferences() !== [];
    }

    /**
     * The values that differ from the persisted ones.
     *
     * @return array<string, string>
     */
    protected function changedPreferences(): array
    {
        $changes = [];

        if ($this->locale !== $this->saved['locale']) {
            $changes['locale'] = $this->locale;
        }

        if ($this->timezone !== $this->saved['timezone']) {
            $changes['timezone'] = $this->timezone;
        }

        if ($this->appearance !== $this->saved['appearance']) {
            $changes['appearance'] = $this->appearance;
        }

        return $changes;
    }
}
