<?php

declare(strict_types=1);

namespace App\Actions\Approvals;

use App\Enums\ApprovalRequestStatus;
use App\Enums\ApprovalRequestType;
use App\Events\Approvals\ApprovalCanceled;
use App\Models\ApprovalRequest;
use App\Models\Organization;
use App\Models\Person;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use InvalidArgumentException;

/**
 * Cancels pending approval requests, on behalf of a user or a lifecycle change.
 */
final class CancelApproval
{
    /**
     * Cancel a pending approval request as its requester.
     */
    public function handle(ApprovalRequest $request, User $actor): bool
    {
        $person = $actor->person;

        if ($person === null || ! $person->is($request->requester)) {
            throw new InvalidArgumentException('This request does not belong to you.');
        }

        if ($request->status->isFinished()) {
            return false;
        }

        $canceled = ApprovalRequest::query()
            ->onlyPendings()
            ->whereKey($request)
            ->update([
                'status' => ApprovalRequestStatus::Canceled,
                'canceled_at' => now(),
            ]);

        if ($canceled === 0) {
            return false;
        }

        $request->refresh();

        event(new ApprovalCanceled($request, $actor));

        return true;
    }

    /**
     * Cancel pending approvals where any of the people is requester or approver.
     *
     * @param  array<int, int|string>  $personIds
     */
    public function invalidateInvolving(
        Organization $organization,
        array $personIds,
        ?ApprovalRequestType $type,
        ?User $actor,
        string $reason,
    ): int {
        if ($personIds === []) {
            return 0;
        }

        $requests = ApprovalRequest::query()
            ->onlyPendings()
            ->forOrganization($organization)
            ->when($type !== null, fn ($query) => $query->ofType($type))
            ->where(fn ($query) => $query
                ->whereIn('requester_person_id', $personIds)
                ->orWhereIn('approver_person_id', $personIds))
            ->get();

        return $this->cancelMany($requests, $actor, $reason);
    }

    /**
     * Cancel the pending approvals the person requested.
     */
    public function invalidateRequestedBy(
        Organization $organization,
        Person $person,
        ?ApprovalRequestType $type,
        ?User $actor,
        string $reason,
    ): int {
        $requests = ApprovalRequest::query()
            ->onlyPendings()
            ->forOrganization($organization)
            ->when($type !== null, fn ($query) => $query->ofType($type))
            ->where('requester_person_id', $person->getKey())
            ->get();

        return $this->cancelMany($requests, $actor, $reason);
    }

    /**
     * Cancel the organization's expired pending approvals.
     */
    public function expire(Organization $organization): int
    {
        $requests = ApprovalRequest::query()
            ->expiredPendings()
            ->forOrganization($organization)
            ->get();

        return $this->cancelMany($requests, null, 'expired');
    }

    /**
     * Cancel the given requests, skipping rows somebody else already finished.
     *
     * @param  Collection<int, ApprovalRequest>  $requests
     */
    private function cancelMany(Collection $requests, ?User $actor, string $reason): int
    {
        $canceled = 0;

        foreach ($requests as $request) {
            $affected = ApprovalRequest::query()
                ->whereKey($request->getKey())
                ->where('status', ApprovalRequestStatus::Pending)
                ->update([
                    'status' => ApprovalRequestStatus::Canceled,
                    'canceled_at' => now(),
                ]);

            if ($affected === 0) {
                continue;
            }

            $request->refresh();
            $canceled++;

            event(new ApprovalCanceled($request, $actor, $reason));
        }

        return $canceled;
    }
}
