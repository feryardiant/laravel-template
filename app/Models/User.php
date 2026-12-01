<?php

declare(strict_types=1);

namespace App\Models;

use App\Actions\Users\CreateUser;
use App\Enums\Locale;
use App\Enums\Role;
use App\Models\Concerns\WithPreferences;
use App\Support\CurrentOrganization;
use App\Support\Preferences;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\RouteKey;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * @property int $id
 * @property string $name
 * @property string $handle
 * @property string $email
 * @property Locale $locale
 * @property string $timezone
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Person $profile
 * @property-read ?Person $person
 * @property-read ?Organization $defaultOrganization
 */
#[Fillable(['name', 'handle', 'email', 'password', 'locale', 'timezone', 'avatar_url'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
#[RouteKey('handle')]
class User extends Authenticatable implements HasLocalePreference, MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, TwoFactorAuthenticatable, WithPreferences;

    /**
     * A display name used before the user has a person profile.
     */
    public ?string $displayName = null;

    /**
     * An avatar path used before the user has a person profile.
     */
    public ?string $displayAvatarPath = null;

    protected static function booted(): void
    {
        static::creating(function (User $user): void {
            if (blank($user->handle)) {
                $user->handle = CreateUser::generateHandle($user->email);
            }
        });

        static::deleting(function (User $user): void {
            $user->notifications()->delete();
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /**
     * Get the user's person profile.
     *
     * @return HasOne<Person, $this>
     */
    public function person(): HasOne
    {
        return $this->hasOne(Person::class);
    }

    /**
     * Get the user's display name from their person profile.
     *
     * Users without a person yet keep a transient name from creation or a factory.
     *
     * @return Attribute<string, string>
     */
    protected function name(): Attribute
    {
        return Attribute::make(
            get: fn (): string => $this->resolvedPerson()->name ?? $this->displayName ?? $this->handle,
            set: function (?string $value): array {
                $this->displayName = $value;

                return [];
            },
        );
    }

    /**
     * Get the user's avatar from their person profile.
     *
     * @return Attribute<?string, ?string>
     */
    protected function avatarUrl(): Attribute
    {
        return Attribute::make(
            get: fn (): ?string => $this->resolvedPerson()->photo_url
                ?? ($this->displayAvatarPath !== null ? route('uploads', ['path' => $this->displayAvatarPath]) : null),
            set: function (?string $value): array {
                $this->displayAvatarPath = $value;

                return [];
            },
        );
    }

    /**
     * Get the user's person profile.
     *
     * @return Attribute<Person, never>
     */
    protected function profile(): Attribute
    {
        return Attribute::make(get: fn (): Person => $this->resolvedPerson() ?? $this->person()->firstOrFail());
    }

    /**
     * Get the user's default workspace.
     *
     * @return Attribute<?Organization, never>
     */
    protected function defaultOrganization(): Attribute
    {
        return Attribute::make(get: fn (): ?Organization => $this->resolvedPerson()?->defaultOrganization());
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
                $preferences = $this->rawPreferences();

                if ($value === null) {
                    unset($preferences['locale']);
                } else {
                    $preferences['locale'] = $value instanceof Locale ? $value->value : $value;
                }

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
            set: function (?string $value): array {
                $preferences = $this->rawPreferences();

                if ($value === null) {
                    unset($preferences['timezone']);
                } else {
                    $preferences['timezone'] = $value;
                }

                // Returned keys are merged raw, bypassing the preferences cast.
                return ['preferences' => $preferences === [] ? null : json_encode($preferences, JSON_THROW_ON_ERROR)];
            },
        );
    }

    /**
     * Get the organizations the user is currently a member of.
     *
     * @return Collection<int, Organization>
     */
    public function organizations(): Collection
    {
        return $this->person?->organizations()->get() ?? new Collection;
    }

    /**
     * Get the user's role in the given organization.
     */
    public function roleIn(Organization $organization): ?Role
    {
        return $this->person?->roleIn($organization);
    }

    /**
     * The active workspace's preferences, then the system defaults.
     *
     * @return array<string, mixed>
     */
    public function preferenceDefaults(): array
    {
        $organization = app(CurrentOrganization::class)->get();

        return $organization instanceof Organization
            ? $organization->preferences->toArray()
            : (new Preferences)->toArray();
    }

    /**
     * Get the user's preferred locale for notifications and mail.
     */
    public function preferredLocale(): string
    {
        return $this->preferences->locale->value;
    }

    /**
     * Resolve the person without caching a missing relation.
     */
    private function resolvedPerson(): ?Person
    {
        if ($this->relationLoaded('person')) {
            $person = $this->getRelation('person');

            return $person instanceof Person ? $person : null;
        }

        $person = $this->person()->first();

        if ($person instanceof Person) {
            $this->setRelation('person', $person);
        }

        return $person;
    }
}
