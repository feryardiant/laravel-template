<?php

declare(strict_types=1);

namespace App\Livewire\OrgSettings;

use App\Enums\Locale;
use App\Livewire\Concerns\HasCurrentOrganization;
use App\Livewire\Concerns\HasPreferenceForm;
use App\Models\Organization;
use DateTimeZone;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Edits the current workspace's default preferences.
 */
class Preferences extends Component
{
    use HasCurrentOrganization;
    use HasPreferenceForm;

    #[Locked]
    public ?int $organizationId = null;

    /**
     * Mount the component.
     */
    public function mount(): void
    {
        $organization = $this->currentOrganization();

        abort_if($organization === null, 404);

        $this->authorize('update', $organization);

        $this->organizationId = $organization->getKey();
        $this->fillFromPreferences($organization->preferences->toArray());
    }

    public function render(): View
    {
        $organization = $this->currentOrganization();

        abort_if($organization === null, 404);

        $this->authorize('update', $organization);

        /** @disregard P1013 */
        return view('livewire.org-settings.preferences', [
            'locales' => Locale::cases(),
            'timezones' => DateTimeZone::listIdentifiers(DateTimeZone::ALL),
            'hasChanges' => $this->hasChanges(),
        ])->title(__('Preferences settings'));
    }

    /**
     * Save the changed workspace preferences.
     */
    public function save(): void
    {
        $organization = $this->requireOrganization([
            404 => static fn (?Organization $organization): bool => $organization === null,
            409 => fn (?Organization $organization): bool => $organization?->getKey() !== $this->organizationId,
        ]);

        $this->authorize('update', $organization);

        $changes = $this->changedPreferences();

        if ($changes === []) {
            return;
        }

        $this->validate([
            'locale' => ['required', Rule::enum(Locale::class)],
            'timezone' => ['required', 'timezone'],
            'appearance' => ['required', Rule::in(['light', 'dark', 'system'])],
        ]);

        $organization->mergePreferences($changes);

        $organization->save();

        $this->saved = [
            'locale' => $this->locale,
            'timezone' => $this->timezone,
            'appearance' => $this->appearance,
        ];

        Flux::toast(
            variant: 'success',
            text: __('Workspace preferences updated. Reload to apply them.'),
            duration: 0,
            link: [
                'label' => __('Reload page'),
                'href' => route('org-settings.preferences'),
            ],
        );
    }
}
