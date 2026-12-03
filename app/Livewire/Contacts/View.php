<?php

declare(strict_types=1);

namespace App\Livewire\Contacts;

use App\Enums\Feature;
use App\Livewire\Concerns\HasCurrentOrganization;
use App\Models\Organization;
use App\Models\OrganizationRelationship;
use App\Models\OrganizationRelationshipPeriod;
use App\Repositories\ContactRepository;
use App\Repositories\RelationshipRepository;
use Illuminate\Contracts\View\View as ViewContract;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * @property-read Collection<int, OrganizationRelationshipPeriod> $history
 */
class View extends Component
{
    use HasCurrentOrganization;

    #[Locked]
    public OrganizationRelationship $contact;

    public function mount(string $stakeholder): void
    {
        $organization = $this->requireOrganization();

        $this->contact = app(ContactRepository::class)->findByUuid($organization, $stakeholder);

        Gate::authorize('viewContact', [$this->contact->stakeholder, $organization]);
    }

    public function render(): ViewContract
    {
        $stakeholder = $this->contact->stakeholder;
        $organization = $this->requireOrganization();

        abort_unless((int) $this->contact->organization_id === (int) $organization->getKey(), 404);

        $contactPerson = $stakeholder instanceof Organization && ! $stakeholder->trashed()
            ? $stakeholder->primaryContact
            : null;

        /** @disregard P1013 */
        return view('livewire.contacts.view', [
            'stakeholder' => $stakeholder,
            'isOrganization' => $this->contact->is_organization,
            'contactPerson' => $contactPerson,
            'showGender' => Feature::ContactGender->enabled($this->currentOrganization()),
            'canManage' => Gate::allows('updateContact', [$stakeholder, $organization]),
            'canDelete' => ! $stakeholder->trashed()
                && Gate::allows('deleteContact', [$stakeholder, $organization]),
        ])->title(__('Contact details'));
    }

    /**
     * Open the delete confirmation for this contact.
     */
    public function confirmDelete(): void
    {
        $organization = $this->requireOrganization();

        Gate::authorize('deleteContact', [$this->contact->stakeholder, $organization]);

        $this->dispatch('delete-contact', contactId: (int) $this->contact->getKey());
    }

    /**
     * Open the edit form for this contact.
     */
    public function openEdit(): void
    {
        $organization = $this->requireOrganization();

        Gate::authorize('updateContact', [$this->contact->stakeholder, $organization]);

        $this->dispatch('edit-contact', contactId: (int) $this->contact->getKey());
    }

    /**
     * Reload the contact after an edit.
     */
    #[On('contact-updated')]
    public function refreshContact(): void
    {
        $this->contact = app(ContactRepository::class)->findById(
            $this->requireOrganization(),
            (int) $this->contact->getKey(),
        );
    }

    /**
     * Leave the deleted contact's tombstone for the list.
     */
    #[On('contact-deleted')]
    public function redirectAfterDelete(): void
    {
        $this->redirectRoute('contacts.index', navigate: true);
    }

    /**
     * The relationship's full stint history.
     *
     * @return Collection<int, OrganizationRelationshipPeriod>
     */
    #[Computed]
    public function history(): Collection
    {
        return app(RelationshipRepository::class)->getForRelationship($this->contact);
    }
}
