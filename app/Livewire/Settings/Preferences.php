<?php

declare(strict_types=1);

namespace App\Livewire\Settings;

use App\Enums\Locale;
use App\Livewire\Concerns\HasPreferenceForm;
use App\Models\User;
use DateTimeZone;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Component;

/**
 * Edits the signed-in user's locale, timezone, and appearance preferences.
 */
class Preferences extends Component
{
    use HasPreferenceForm;

    /**
     * Mount the component.
     */
    public function mount(): void
    {
        $this->fillFromPreferences($this->user()->preferences->toArray());
    }

    public function render(): View
    {
        /** @disregard P1013 */
        return view('livewire.settings.preferences', [
            'locales' => Locale::cases(),
            'timezones' => DateTimeZone::listIdentifiers(DateTimeZone::ALL),
            'hasChanges' => $this->hasChanges(),
        ])->title(__('Preferences settings'));
    }

    /**
     * Save the changed preferences.
     */
    public function save(): void
    {
        $changes = $this->changedPreferences();

        if ($changes === []) {
            return;
        }

        $this->validate([
            'locale' => ['required', Rule::enum(Locale::class)],
            'timezone' => ['required', 'timezone'],
            'appearance' => ['required', Rule::in(['light', 'dark', 'system'])],
        ]);

        $user = $this->user();

        $user->mergePreferences($changes);
        $user->save();

        $this->saved = [
            'locale' => $this->locale,
            'timezone' => $this->timezone,
            'appearance' => $this->appearance,
        ];

        Flux::toast(
            variant: 'success',
            text: __('Your preferences have been updated. Reload to apply them.'),
            duration: 0,
            link: [
                'label' => __('Reload page'),
                'href' => route('preferences.edit'),
            ],
        );
    }

    private function user(): User
    {
        $user = Auth::user();

        abort_unless($user instanceof User, 403);

        return $user;
    }
}
