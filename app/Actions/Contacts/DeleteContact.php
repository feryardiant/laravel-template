<?php

declare(strict_types=1);

namespace App\Actions\Contacts;

use App\Actions\FileStorage;
use App\Actions\Relationships\RelationshipTimeline;
use App\Enums\RelationshipPeriodReason;
use App\Events\Contacts\ContactDeleted;
use App\Models\Organization;
use App\Models\OrganizationRelationship;
use App\Models\Person;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;

/**
 * Deletes tenant contacts and their no longer shared entities.
 */
final class DeleteContact
{
    public function __construct(
        private FileStorage $fileStorage,
        private RelationshipTimeline $timeline,
    ) {
        // .
    }

    /**
     * Delete a tenant contact.
     */
    public function handle(Organization $tenant, int $contactId, bool $cleanupFiles = true, ?User $actor = null): bool
    {
        return $this->handleMany($tenant, [$contactId], $cleanupFiles, $actor) > 0;
    }

    /**
     * Delete several tenant contacts in one transaction.
     *
     * The relationship is always detached. The entity (and an organization's
     * contact person) is soft-deleted only when it is not shared with another
     * tenant. Store paths are deleted after the transaction commits.
     *
     * @param  array<int, int|string>  $contactIds
     */
    public function handleMany(Organization $tenant, array $contactIds, bool $cleanupFiles = true, ?User $actor = null): int
    {
        $ids = array_values(array_unique(array_map('intval', $contactIds)));

        if ($ids === []) {
            return 0;
        }

        $paths = [];

        $deleted = DB::transaction(function () use ($tenant, $ids, $actor, &$paths): int {
            $contacts = OrganizationRelationship::query()
                ->forOrganization($tenant)
                ->externals()
                ->hasStakeholder()
                ->whereKey($ids)
                ->withStakeholderAndPrimaryContact()
                ->get();

            if ($contacts->count() !== \count($ids)) {
                throw (new ModelNotFoundException)->setModel(OrganizationRelationship::class);
            }

            // Serialize with a concurrent reuse or credential change, once per
            // stakeholder instead of once per contact.
            $stakeholders = $this->lockStakeholders($contacts);
            $deleted = 0;

            foreach ($contacts as $contact) {
                $stakeholder = $stakeholders[$contact->stakeholder_type][$contact->stakeholder_id] ?? null;

                if ($stakeholder === null) {
                    throw (new ModelNotFoundException)->setModel(OrganizationRelationship::class);
                }

                $contact->setRelation('stakeholder', $stakeholder);
                $removeOwned = $contact->canDeleteEntityFor($tenant);

                if ($removeOwned) {
                    $paths = array_merge($paths, $stakeholder instanceof Organization
                        ? [
                            $stakeholder->getRawOriginal('logo_url'),
                            $stakeholder->primaryContact?->getRawOriginal('photo_url'),
                        ]
                        : [$stakeholder->getRawOriginal('photo_url')]);
                }

                $period = $this->timeline->close($contact, RelationshipPeriodReason::Deleted, $actor);

                OrganizationRelationship::query()
                    ->forOrganization($tenant)
                    ->externals()
                    ->whereKey($contact->getKey())
                    ->delete();

                event(new ContactDeleted($tenant, $actor, $stakeholder, ! $removeOwned, $period));

                if ($removeOwned) {
                    $contactPerson = $stakeholder instanceof Organization
                        ? $stakeholder->primaryContact
                        : null;

                    $stakeholder->delete();
                    $contactPerson?->delete();
                }

                $deleted++;
            }

            return $deleted;
        });

        $paths = array_values(array_filter($paths));

        if ($cleanupFiles) {
            foreach ($paths as $path) {
                $this->fileStorage->delete($path);
            }
        }

        return $deleted;
    }

    /**
     * Lock every stakeholder in the batch, keyed by morph class and id.
     *
     * @param  Collection<int, OrganizationRelationship>  $contacts
     * @return array<string, Collection<int, Organization>|Collection<int, Person>>
     */
    private function lockStakeholders(Collection $contacts): array
    {
        $organizationType = (new Organization)->getMorphClass();
        $personType = (new Person)->getMorphClass();

        $organizationIds = $contacts->where('stakeholder_type', $organizationType)->pluck('stakeholder_id')->all();

        $organizations = $organizationIds === []
            ? new Collection
            : Organization::query()
                ->withTrashed()
                ->whereKey($organizationIds)
                ->lockForUpdate()
                ->get()
                ->keyBy(fn (Organization $organization): int => $organization->getKey());

        $personIds = [
            ...$contacts->where('stakeholder_type', $personType)->pluck('stakeholder_id')->all(),
            ...$organizations->pluck('contact_id')->all(),
        ];

        $people = $personIds === []
            ? new Collection
            : Person::query()
                ->withTrashed()
                ->whereKey($personIds)
                ->lockForUpdate()
                ->get()
                ->keyBy(fn (Person $person): int => $person->getKey());

        foreach ($organizations as $organization) {
            $organization->setRelation('primaryContact', $people->get($organization->contact_id));
        }

        return [$organizationType => $organizations, $personType => $people];
    }
}
