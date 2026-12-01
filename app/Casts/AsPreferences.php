<?php

declare(strict_types=1);

namespace App\Casts;

use App\Models\Organization;
use App\Models\User;
use App\Support\Preferences;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * Cast the JSON `preferences` column to a resolved Preferences value object.
 *
 * Stored values are merged over the model's defaults, so a user preference
 * wins over the workspace default, which wins over the system default.
 *
 * @implements CastsAttributes<Preferences, Preferences|array<string, mixed>|null>
 */
final class AsPreferences implements CastsAttributes
{
    /**
     * Never cache the resolved object: Eloquent writes cached cast objects back
     * into the stored column, which would persist inherited defaults.
     */
    public bool $withoutObjectCaching = true;

    /**
     * @param  Organization|User  $model
     * @param  array<string, mixed>  $attributes
     */
    public function get(Model $model, string $key, mixed $value, array $attributes): Preferences
    {
        return new Preferences($this->decode($value), $model->preferenceDefaults());
    }

    /**
     * @param  Organization|User  $model
     * @param  Preferences|array<string, mixed>|null  $value
     * @param  array<string, mixed>  $attributes
     */
    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if (! \is_array($value) || empty($value)) {
            return null;
        }

        return json_encode($model->preferences->merge($value), JSON_THROW_ON_ERROR);
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(mixed $value): array
    {
        if ($value === null) {
            return [];
        }

        $preferences = json_decode((string) $value, true);

        return \is_array($preferences) ? $preferences : [];
    }
}
