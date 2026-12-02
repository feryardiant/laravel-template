<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Casts\AsPreferences;
use App\Enums\Locale;
use App\Support\Preferences;
use Illuminate\Database\Eloquent\Casts\Attribute;

/**
 * Resolves the JSON `preferences` column against the preference hierarchy.
 *
 * @property Locale $locale
 * @property string $timezone
 * @property-read Preferences $preferences
 * @property-write array<string, mixed> $preferences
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
            'locale',
            'timezone',
            'preferences',
        ]);
    }

    /**
     * Get the user's preferred locale from their preferences.
     *
     * @return Attribute<Locale, Locale|string|null>
     */
    protected function locale(): Attribute
    {
        return Attribute::make(
            get: fn (): Locale => $this->preferences->locale,
            set: function (Locale|string|null $value): array {
                if ($value instanceof Locale) {
                    $value = $value->value;
                }

                $preferences = $this->preferences->merge(['locale' => $value]);

                // Returned keys are merged raw, bypassing the preferences cast.
                return ['preferences' => $preferences->values === [] ? null : json_encode($preferences, JSON_THROW_ON_ERROR)];
            },
        )->withoutObjectCaching();
    }

    /**
     * Get the user's timezone from their preferences, falling back to the system default.
     *
     * @return Attribute<string, string|null>
     */
    protected function timezone(): Attribute
    {
        return Attribute::make(
            get: fn (): string => $this->preferences->timezone,
            set: function (?string $value): array {
                $preferences = $this->preferences->merge(['timezone' => $value]);

                // Returned keys are merged raw, bypassing the preferences cast.
                return ['preferences' => $preferences->values === [] ? null : json_encode($preferences, JSON_THROW_ON_ERROR)];
            },
        )->withoutObjectCaching();
    }

    /**
     * The preferences the stored values fall back to.
     *
     * @return array<string, mixed>
     */
    public function preferenceDefaults(): array
    {
        return [];
    }
}
