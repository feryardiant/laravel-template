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
            set: function (Locale|string|null $value, array $attributes): array {
                if ($value instanceof Locale) {
                    $value = $value->value;
                }

                $preferences = Preferences::from($attributes['preferences'] ?? null)
                    ->merge(['locale' => $value])
                    ->values;

                // Returned keys are merged raw, bypassing the preferences cast.
                return ['preferences' => $preferences === [] ? null : json_encode($preferences, JSON_THROW_ON_ERROR)];
            },
        );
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
            set: function (?string $value, array $attributes): array {
                $preferences = Preferences::from($attributes['preferences'] ?? null)
                    ->merge(['timezone' => $value])
                    ->values;

                // Returned keys are merged raw, bypassing the preferences cast.
                return ['preferences' => $preferences === [] ? null : json_encode($preferences, JSON_THROW_ON_ERROR)];
            },
        );
    }

    /**
     * Merge the given values into the stored preferences.
     *
     * @param  array<string, mixed>  $preferences
     */
    public function mergePreferences(array $preferences): Preferences
    {
        return $this->preferences->merge($preferences);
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
