<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Casts\AsPreferences;
use App\Support\Preferences;

/**
 * Resolves the JSON `preferences` column against the preference hierarchy.
 *
 * @property Preferences $preferences
 */
trait WithPreferences
{
    /**
     * Initialize the trait.
     */
    final protected function initializeWithPreferences(): void
    {
        $this->mergeCasts([
            'preferences' => AsPreferences::class,
        ]);

        $this->mergeFillable([
            'preferences',
        ]);
    }

    /**
     * The stored preferences, before defaults are merged.
     *
     * Reads the pending attribute, so a set value is not lost when another
     * preference key is written before the model is saved.
     *
     * @return array<string, mixed>
     */
    public function rawPreferences(): array
    {
        $value = $this->attributes['preferences'] ?? null;

        if (\is_array($value)) {
            return $value;
        }

        if (! \is_string($value) || $value === '') {
            return [];
        }

        $preferences = json_decode($value, true);

        return \is_array($preferences) ? $preferences : [];
    }

    /**
     * Merge the given values into the stored preferences.
     *
     * @param  array<string, mixed>  $preferences
     */
    public function mergePreferences(array $preferences): void
    {
        $merged = [...$this->rawPreferences(), ...$preferences];

        $this->attributes['preferences'] = $merged === []
            ? null
            : json_encode($merged, JSON_THROW_ON_ERROR);
    }

    /**
     * The preferences the stored values fall back to.
     *
     * @return array<string, mixed>
     */
    public function preferenceDefaults(): array
    {
        return (new Preferences)->toArray();
    }
}
