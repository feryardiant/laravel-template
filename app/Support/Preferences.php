<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\Locale;
use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * The resolved preference values, defaulting to the system values.
 *
 * @implements Arrayable<string, mixed>
 */
final readonly class Preferences implements Arrayable, JsonSerializable
{
    /** @var 'light'|'dark'|'system' */
    public string $appearance;

    public Locale $locale;

    public string $timezone;

    /**
     * @param  array<string, mixed>  $values
     * @param  array<string, mixed>  $defaults
     */
    public function __construct(
        public array $values = [],
        private array $defaults = [],
    ) {
        $merged = array_filter([...$defaults, ...$values]);

        $this->appearance = match ($merged['appearance'] ?? null) {
            'light', 'dark', 'system' => $merged['appearance'],
            default => 'system',
        };

        $systemLocale = (string) config('app.default_locale');
        $this->locale = Locale::tryFrom($merged['locale'] ?? $systemLocale) ?: Locale::from($systemLocale);

        $this->timezone = $merged['timezone'] ?? (string) config('app.timezone');
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public function merge(array $values): self
    {
        $merged = $this->values;

        foreach ($values as $key => $value) {
            if (empty($value) || ($this->defaults[$key] ?? null) === $value) {
                unset($merged[$key]);

                continue;
            }

            $merged[$key] = $value;
        }

        return new self($merged, $this->defaults);
    }

    /**
     * @return array{appearance: 'light'|'dark'|'system', locale: string, timezone: string}
     */
    public function toArray(): array
    {
        return [
            'appearance' => $this->appearance,
            'locale' => $this->locale->value,
            'timezone' => $this->timezone,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return $this->values;
    }
}
