<?php

declare(strict_types=1);

namespace App\Actions\Memberships;

use App\Actions\Approvals\CancelApproval;
use App\Actions\Relationships\RelationshipTimeline;
use App\Enums\RelationshipPeriodReason;
use App\Events\Memberships\MemberRemoved;
use App\Models\Organization;
use App\Models\OrganizationRelationship;
use App\Models\Person;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Detaches one or more people from an organization.
 */
final class RemoveMember
{
    public function __construct(
        private RelationshipTimeline $timeline,
        private CancelApproval $approvals,
    ) {
        // .
    }

    /**
     * Remove a person from the organization.
     */
    public function handle(Organization $organization, Person $person, ?User $actor = null): bool
    {
        return $this->handleMany($organization, new Collection([$person]), $actor)->isNotEmpty();
    }

    /**
     * Remove several people from the organization in one transaction.
     *
     * @param  Collection<int, Person>  $persons
     * @return Collection<int, Person>
     */
    public function handleMany(Organization $organization, Collection $persons, ?User $actor = null): Collection
    {
        if ($persons->isEmpty()) {
            return new Collection;
        }

        return DB::transaction(function () use ($organization, $persons, $actor): Collection {
            $organization = Organization::query()->whereKey($organization->getKey())->lockForUpdate()->first();

            if ($organization === null) {
                return new Collection;
            }

            // Owners only leave through `LeaveOrganization` or an ownership
            // transfer, even when the removal was authorized before a transfer.
            // Only people still in the organization are detached, so a repeated
            // or stale request cannot emit another removal event.
            $removed = $organization->members()
                ->whereKey($persons->modelKeys())
                ->get()
                ->reject(
                    fn (Person $person): bool => $person->membershipIn($organization)?->role?->isOwner() === true,
                );

            if ($removed->isEmpty()) {
                return $removed;
            }

            $periods = [];

            foreach ($removed->pluck('pivot') as $relationship) {
                $periods[$relationship->stakeholder_id] = $this->timeline->close(
                    $relationship,
                    RelationshipPeriodReason::Removed,
                    $actor,
                );
            }

            OrganizationRelationship::query()
                ->forOrganization($organization)
                ->whereStakeholderType((new Person)->getMorphClass())
                ->members()
                ->whereIn('stakeholder_id', $removed->modelKeys())
                ->delete();

            // One grouped read for the event payload instead of one exists()
            // per person.
            $remaining = OrganizationRelationship::query()
                ->whereStakeholderType((new Person)->getMorphClass())
                ->members()
                ->started()
                ->notExpired()
                ->whereIn('organization_id', Organization::query()->select('id'))
                ->whereIn('stakeholder_id', $removed->modelKeys())
                ->distinct()
                ->pluck('stakeholder_id')
                ->flip();

            $this->approvals->invalidateInvolving(
                $organization,
                $removed->modelKeys(),
                null,
                $actor,
                'member_removed',
            );

            foreach ($removed as $person) {
                event(new MemberRemoved(
                    $organization,
                    $actor,
                    $person,
                    $actor === null ? 'system' : 'manager',
                    ! $remaining->has($person->getKey()),
                    $periods[$person->getKey()] ?? null
                ));
            }

            return $removed;
        });
    }
}
