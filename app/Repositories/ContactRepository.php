<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Enums\OrganizationRelationshipType;
use App\Models\Builders\OrganizationRelationshipBuilder;
use App\Models\Organization;
use App\Models\OrganizationRelationship;
use App\Models\Person;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Reads a tenant's contact relationships and reusable counterparties.
 */
final class ContactRepository
{
    /**
     * Paginate the tenant's external contacts.
     *
     * @param  array{type?: string|null, status?: string|null, kind?: string|null, registeredFrom?: string|null, registeredTo?: string|null, timezone?: string|null}  $filters
     * @return LengthAwarePaginator<int, OrganizationRelationship>
     */
    public function get(
        Organization $tenant,
        string $search = '',
        string $sortDirection = 'desc',
        array $filters = [],
        int $perPage = 10,
    ): LengthAwarePaginator {
        $term = trim($search);
        $direction = $sortDirection === 'asc' ? 'asc' : 'desc';
        $type = $filters['type'] ?? null;
        $type = OrganizationRelationshipType::tryFrom($type ?? '')?->isExternal() === true ? $type : null;
        $status = $filters['status'] ?? null;
        $kind = $filters['kind'] ?? null;
        $timezone = $filters['timezone'] ?? 'UTC';
        $from = $filters['registeredFrom'] ?? null;
        $from = $from === null || $from === ''
            ? null
            : CarbonImmutable::parse($from, $timezone)->startOfDay()->utc()->toDateTimeString();
        $to = $filters['registeredTo'] ?? null;
        $to = $to === null || $to === ''
            ? null
            : CarbonImmutable::parse($to, $timezone)->endOfDay()->utc()->toDateTimeString();

        return OrganizationRelationship::query()
            ->forOrganization($tenant)
            ->externals()
            ->select('organization_relationships.*')
            ->hasStakeholder()
            ->leftJoin('people', function (JoinClause $join): void {
                $join->on('people.id', '=', 'organization_relationships.stakeholder_id')
                    ->where('organization_relationships.stakeholder_type', '=', (new Person)->getMorphClass());
            })
            ->leftJoin('organizations', function (JoinClause $join): void {
                $join->on('organizations.id', '=', 'organization_relationships.stakeholder_id')
                    ->where('organization_relationships.stakeholder_type', '=', (new Organization)->getMorphClass());
            })
            ->when($term !== '', fn (Builder $query): Builder => $query->where(function (Builder $query) use ($term): void {
                $query->whereLike('people.name', "%{$term}%")
                    ->orWhereLike('organizations.name', "%{$term}%")
                    ->orWhereIn(
                        'organizations.contact_id',
                        Person::withTrashed()->select('id')->whereLike('name', "%{$term}%"),
                    );
            }))
            ->when($type !== null, fn (Builder $query): Builder => $query->where('organization_relationships.type', $type))
            ->when($status === 'active', fn (Builder $query): Builder => $query->started()->notExpired())
            ->when($status === 'scheduled', fn (Builder $query): Builder => $query->whereDate('organization_relationships.start_date', '>', today()))
            ->when($status === 'expired', fn (Builder $query): Builder => $query->expired())
            ->when($kind === 'organization', fn (Builder $query): Builder => $query->where('organization_relationships.stakeholder_type', (new Organization)->getMorphClass()))
            ->when($kind === 'individual', fn (Builder $query): Builder => $query->where('organization_relationships.stakeholder_type', (new Person)->getMorphClass()))
            ->when($from !== null, fn (Builder $query): Builder => $query->whereRaw('COALESCE(people.created_at, organizations.created_at) >= ?', [$from]))
            ->when($to !== null, fn (Builder $query): Builder => $query->whereRaw('COALESCE(people.created_at, organizations.created_at) <= ?', [$to]))
            ->orderByRaw("COALESCE(people.created_at, organizations.created_at) {$direction}")
            ->orderBy('organization_relationships.id', $direction)
            ->withStakeholderAndPrimaryContact()
            ->paginate($perPage);
    }

    /**
     * List active external contacts finishing inside the range.
     *
     * @param  array{start: string, end: string}  $range
     * @return Collection<int, OrganizationRelationship>
     */
    public function getExpiring(Organization $organization, array $range, int $limit = 5): Collection
    {
        return OrganizationRelationship::query()
            ->forOrganization($organization)
            ->externals()
            ->notExpired()
            ->finishingBetween($range['start'], $range['end'])
            ->started()
            ->withStakeholder()
            ->orderBy('finish_date')
            ->limit($limit)
            ->get();
    }

    /**
     * Count active external contacts finishing inside the range.
     *
     * @param  array{start: string, end: string}  $range
     */
    public function countExpiring(Organization $organization, array $range): int
    {
        return OrganizationRelationship::query()
            ->forOrganization($organization)
            ->externals()
            ->notExpired()
            ->finishingBetween($range['start'], $range['end'])
            ->started()
            ->count();
    }

    /**
     * Count external contacts whose relationship started inside the range.
     *
     * @param  array{start: string, end: string}  $range
     */
    public function countRecent(Organization $organization, array $range): int
    {
        return OrganizationRelationship::query()
            ->forOrganization($organization)
            ->externals()
            ->startedBetween($range['start'], $range['end'])
            ->count();
    }

    /**
     * Resolve a contact by its stakeholder UUID.
     */
    public function findByUuid(Organization $tenant, string $uuid): OrganizationRelationship
    {
        return $this->query($tenant)
            ->hasStakeholder($uuid)
            ->firstOrFail();
    }

    /**
     * Resolve a contact by its relationship id.
     */
    public function findById(Organization $tenant, int $contactId): OrganizationRelationship
    {
        return $this->query($tenant)
            ->hasStakeholder()
            ->whereKey($contactId)
            ->firstOrFail();
    }

    /**
     * Resolve a reusable contact candidate from its "{type}:{uuid}" reference.
     */
    public function findByReference(Organization $tenant, string $reference): Organization|Person
    {
        [$type, $uuid] = array_pad(explode(':', $reference, 2), 2, null);

        $class = match ($type) {
            'organization' => Organization::class,
            'individual' => Person::class,
            default => throw (new ModelNotFoundException)->setModel(Organization::class),
        };

        if ($uuid === null || $uuid === '') {
            throw (new ModelNotFoundException)->setModel($class);
        }

        /** @var Organization|Person $entity */
        $entity = $class::query()->where('uuid', $uuid)->firstOrFail();

        if ($entity instanceof Organization && $entity->is($tenant)) {
            throw (new ModelNotFoundException)->setModel($class);
        }

        $registeredElsewhere = OrganizationRelationship::query()
            ->forStakeholder($entity)
            ->externals()
            ->outsideOrganization($tenant)
            ->exists();

        $ownExpired = OrganizationRelationship::query()
            ->forOrganization($tenant)
            ->forStakeholder($entity)
            ->externals()
            ->expired()
            ->exists();

        $ownCurrent = OrganizationRelationship::query()
            ->forOrganization($tenant)
            ->forStakeholder($entity)
            ->externals()
            ->notExpired()
            ->exists();

        if ((! $registeredElsewhere && ! $ownExpired) || $ownCurrent) {
            throw (new ModelNotFoundException)->setModel($class);
        }

        return $entity;
    }

    /**
     * Resolve the tenant's expired relationship for a reusable entity.
     */
    public function findExpiredRelationshipFor(Organization $tenant, Organization|Person $entity): ?OrganizationRelationship
    {
        return OrganizationRelationship::query()
            ->forOrganization($tenant)
            ->forStakeholder($entity)
            ->externals()
            ->expired()
            ->first();
    }

    /**
     * Build the tenant-scoped external contact query.
     */
    private function query(Organization $tenant): OrganizationRelationshipBuilder
    {
        return OrganizationRelationship::query()
            ->forOrganization($tenant)
            ->externals()
            ->withStakeholderAndPrimaryContact();
    }
}
