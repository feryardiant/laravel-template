<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\Locale;
use Illuminate\Contracts\Support\Arrayable;

/**
 * The resolved preference values, defaulting to the system values.
 *
 * @implements Arrayable<string, mixed>
 */
final readonly class Preferences implements Arrayable
{
    /** @var 'light'|'dark'|'system' */
    public string $appearance;

    public Locale $locale;

    public string $timezone;

    public function __construct(
        ?string $appearance = null,
        ?string $locale = null,
        ?string $timezone = null,
    ) {
        $this->appearance = match ($appearance) {
            'light', 'dark', 'system' => $appearance,
            default => 'system',
        };
        $this->locale = Locale::tryFrom($locale ?? '') ?? Locale::from((string) config('app.default_locale'));
        $this->timezone = $timezone ?? (string) config('app.timezone');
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
}
