<?php

declare(strict_types=1);

namespace App\Actions\Memberships;

use App\Actions\Approvals\CancelApproval;
use App\Actions\Relationships\RelationshipTimeline;
use App\Enums\ApprovalRequestType;
use App\Enums\RelationshipPeriodReason;
use App\Enums\Role;
use App\Events\Memberships\MemberRoleChanged;
use App\Models\Organization;
use App\Models\OrganizationRelationship;
use App\Models\OrganizationRelationshipPeriod;
use App\Models\Person;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Changes a member's role within an organization.
 */
final class ChangeMemberRole
{
    public function __construct(
        private RelationshipTimeline $timeline,
        private CancelApproval $approvals,
    ) {
        // .
    }

    /**
     * Promote a member from member to admin.
     */
    public function promote(Organization $organization, Person $person, User $actor): bool
    {
        return $this->change($organization, $person, $actor, Role::Member, Role::Admin);
    }

    /**
     * Demote an admin back to member.
     */
    public function demote(Organization $organization, Person $person, User $actor): bool
    {
        return $this->change($organization, $person, $actor, Role::Admin, Role::Member);
    }

    /**
     * Set a member's role within the organization.
     */
    public function setRole(Organization $organization, Person $person, Role $newRole, User $actor): bool
    {
        if ($newRole->isOwner()) {
            return false;
        }

        $currentRole = null;

        $changed = DB::transaction(function () use ($organization, $person, $newRole, $actor, &$currentRole): bool {
            $relationship = OrganizationRelationship::query()
                ->forOrganization($organization)
                ->forMember($person)
                ->started()
                ->notExpired()
                ->lockForUpdate()
                ->first();

            $currentRole = $relationship?->role;

            // A transfer may have promoted the target after the caller checked.
            if ($currentRole === null || $currentRole->isOwner() || $currentRole === $newRole) {
                return false;
            }

            $period = $this->updateRole($organization, $person, $newRole, $actor, $relationship);

            event(new MemberRoleChanged($organization, $currentRole, $newRole, $person, $actor, $period));

            return true;
        });

        if (! $changed || $currentRole === null) {
            return false;
        }

        return true;
    }

    /**
     * Change the role when the member still holds the expected one.
     */
    private function change(
        Organization $organization,
        Person $person,
        User $actor,
        Role $expected,
        Role $newRole,
    ): bool {
        if ($person->roleIn($organization) !== $expected) {
            return false;
        }

        return $this->setRole($organization, $person, $newRole, $actor);
    }

    /**
     * Apply the role change and cancel the member's pending leave request.
     */
    private function updateRole(
        Organization $organization,
        Person $person,
        Role $role,
        User $actor,
        OrganizationRelationship $relationship,
    ): OrganizationRelationshipPeriod {
        $this->timeline->close($relationship, RelationshipPeriodReason::RoleChanged, $actor);

        $relationship->update(['role' => $role]);

        $period = $this->timeline->open($relationship, today());

        // A role change invalidates an admin's pending request to leave.
        $this->approvals->invalidateRequestedBy(
            $organization,
            $person,
            ApprovalRequestType::MembershipLeave,
            $actor,
            'role_changed',
        );

        return $period;
    }
}
