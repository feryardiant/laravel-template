<?php

declare(strict_types=1);

namespace App\Livewire\Settings\Organizations;

use App\Actions\Organizations\CreateOrganization;
use App\Concerns\ProfileValidationRules;
use App\Enums\SubsidiaryKind;
use App\Models\Organization;
use App\Models\User;
use App\Repositories\OrganizationRepository;
use App\Support\CurrentOrganization;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * @property-read Collection<int, array{id: int, name: string}> $parentOptions
 * @property-read list<SubsidiaryKind> $kinds
 */
class Create extends Component
{
    use ProfileValidationRules, WithFileUploads;

    public bool $internal = false;

    public bool $showModal = false;

    public string $name = '';

    public ?string $parentId = null;

    public ?string $kind = null;

    /**
     * @var mixed
     */
    public $logo = null;

    /**
     * Mount the component.
     */
    public function mount(bool $internal = false): void
    {
        $this->internal = $internal;
    }

    public function render(): View
    {
        return view('livewire.settings.organizations.create');
    }

    /**
     * Open the create-organization flyout.
     */
    #[On('create-organization')]
    public function open(): void
    {
        if ($this->internal) {
            $root = Organization::query()->rootTenant()->first();

            abort_if($root === null, 404);

            $this->authorize('createSubsidiary', $root);
        }

        $this->reset('name', 'parentId', 'logo', 'kind');
        $this->kind = SubsidiaryKind::Subsidiary->value;
        $this->resetValidation();
        $this->showModal = true;
    }

    /**
     * Organizations that can act as the parent.
     *
     * @return Collection<int, array{id: int, name: string}>
     */
    #[Computed]
    public function parentOptions(): Collection
    {
        /** @var User $user */
        $user = Auth::user();

        if ($this->internal) {
            $root = Organization::query()->rootTenant()->first();

            return $root === null
                ? collect()
                : app(OrganizationRepository::class)->getSubsidiaryOptions($root);
        }

        return app(OrganizationRepository::class)
            ->getCreatable($user, internal: false)
            ->map(fn (Organization $organization): array => [
                'id' => (int) $organization->getKey(),
                'name' => $organization->name,
            ])
            ->values();
    }

    /**
     * The kinds a child organization can have.
     *
     * @return list<SubsidiaryKind>
     */
    #[Computed]
    public function kinds(): array
    {
        return SubsidiaryKind::cases();
    }

    /**
     * Create the organization and make it the current one.
     */
    public function create(CreateOrganization $createOrganization): void
    {
        /** @var User $user */
        $user = Auth::user();

        // The parent list is only needed when a parent was actually picked.
        $parents = $this->parentId === null ? null : $this->parentOptions();

        $validated = $this->validate([
            'name' => $this->nameRules(),
            'parentId' => [
                'nullable',
                'integer',
                ...($parents === null ? [] : [Rule::in($parents->pluck('id')->all())]),
            ],
            'kind' => ['nullable', Rule::enum(SubsidiaryKind::class)],
            'logo' => ['nullable', 'image', 'max:2048'],
        ]);

        $parent = $validated['parentId'] === null
            ? null
            : Organization::query()->findOrFail((int) $validated['parentId']);

        if ($this->internal) {
            $root = Organization::query()->rootTenant()->first();

            abort_if($root === null, 404);

            $this->authorize('createSubsidiary', $root);

            $parent ??= $root;
        }

        $kind = $parent === null
            ? null
            : SubsidiaryKind::from((string) ($validated['kind'] ?? SubsidiaryKind::Subsidiary->value));

        $organization = $createOrganization->handle(
            $user,
            $validated['name'],
            $parent,
            $this->logo instanceof UploadedFile ? $this->logo : null,
            $kind,
        );

        if (! $this->internal) {
            app(CurrentOrganization::class)->switch($organization);
        }

        $this->reset('showModal', 'name', 'parentId', 'logo', 'kind');

        $this->dispatch('organization-created');

        Flux::toast(
            variant: 'success',
            text: __(':name has been created.', ['name' => $organization->name]),
            link: $this->internal
                ? null
                : [
                    'label' => __('Open organization settings'),
                    'href' => route('org-settings.general'),
                ],
        );
    }

    /**
     * Clear the pending logo.
     */
    public function clearLogo(): void
    {
        $this->logo = null;
    }
}
