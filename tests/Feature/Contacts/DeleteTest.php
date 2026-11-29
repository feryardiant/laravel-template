<?php

declare(strict_types=1);

use App\Actions\Contacts\CreateContact;
use App\Actions\Contacts\DeleteContact;
use App\Actions\Tenancies\ToggleFeature;
use App\Enums\ContactDetailType;
use App\Enums\Feature;
use App\Enums\OrganizationRelationshipType;
use App\Enums\Role;
use App\Livewire\Contacts\Partials\DeleteContactModal;
use App\Livewire\Contacts\Partials\DeleteContactsModal;
use App\Models\ContactDetail;
use App\Models\Organization;
use App\Models\OrganizationRelationship;
use App\Models\Person;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use RuntimeException;

use function Pest\Laravel\get;

uses(RefreshDatabase::class);

test('deleting an individual contact detaches it and soft-deletes the owned person', function () {
    $organization = Organization::factory()->create();

    actingAsMember($organization, Role::Admin);

    $person = contactIndividual($organization, ['name' => 'Delete Me']);
    $relationshipId = contactRelationshipId($organization, $person);

    app(DeleteContact::class)->handle($organization, $relationshipId);

    expect(OrganizationRelationship::query()->find($relationshipId))->toBeNull();
    expect(Person::withTrashed()->find($person->getKey())?->trashed())->toBeTrue();
});

test('deleting a shared contact only detaches the relationship', function () {
    $owner = Organization::factory()->create();
    $other = Organization::factory()->create();

    actingAsMember($owner, Role::Admin);

    $person = contactIndividual($owner, ['name' => 'Shared Delete']);
    $other->personCounterparties()->attach($person, ['type' => OrganizationRelationshipType::Customer]);

    $relationshipId = contactRelationshipId($owner, $person);

    app(DeleteContact::class)->handle($owner, $relationshipId);

    expect(OrganizationRelationship::query()->find($relationshipId))->toBeNull();
    expect(Person::withTrashed()->find($person->getKey())?->trashed())->toBeFalse();
    expect(OrganizationRelationship::query()
        ->forOrganization($other)
        ->forStakeholder($person)
        ->exists())->toBeTrue();
});

test('deleting an organization contact removes the organization and its contact person together', function () {
    $organization = Organization::factory()->create();

    actingAsMember($organization, Role::Admin);

    $contact = contactOrganization($organization, ['name' => 'Delete Org']);
    $contactPerson = $contact->primaryContact;
    $relationshipId = contactRelationshipId($organization, $contact);

    app(DeleteContact::class)->handle($organization, $relationshipId);

    expect(OrganizationRelationship::query()->find($relationshipId))->toBeNull();
    expect(Organization::withTrashed()->find($contact->getKey())?->trashed())->toBeTrue();
    expect(Person::withTrashed()->find($contactPerson?->getKey())?->trashed())->toBeTrue();
});

test('deleting a tenant organization contact keeps the organization', function () {
    $organization = Organization::factory()->create();

    actingAsMember($organization, Role::Admin);

    $contact = contactOrganization($organization, ['name' => 'Tenant Counterparty']);
    $contact->update(['is_tenant' => true]);

    $relationshipId = contactRelationshipId($organization, $contact);

    app(DeleteContact::class)->handle($organization, $relationshipId);

    expect(OrganizationRelationship::query()->find($relationshipId))->toBeNull();
    expect(Organization::withTrashed()->find($contact->getKey())?->trashed())->toBeFalse();
});

test('deleting a contact removes its stored photo', function () {
    Storage::fake();

    $organization = Organization::factory()->create();

    actingAsMember($organization, Role::Admin);

    $person = contactIndividual($organization, ['name' => 'Photo Delete']);
    $person->update(['photo_url' => 'photos/delete.jpg']);
    Storage::disk()->put('photos/delete.jpg', 'photo');

    app(DeleteContact::class)->handle($organization, contactRelationshipId($organization, $person));

    /** @disregard */
    Storage::disk()->assertMissing('photos/delete.jpg');
});

test('a contact deletion still refreshes the list when file cleanup fails', function () {
    $organization = Organization::factory()->create();

    actingAsMember($organization, Role::Admin);

    $person = contactIndividual($organization, ['name' => 'Cleanup Fail']);
    $person->update(['photo_url' => 'photos/fail.jpg']);
    $relationshipId = contactRelationshipId($organization, $person);

    Storage::shouldReceive('disk')->andReturnSelf();
    Storage::shouldReceive('delete')->andThrow(new RuntimeException('Disk unavailable.'));

    Livewire::test(DeleteContactModal::class)
        ->call('confirm', $relationshipId)
        ->call('delete')
        ->assertDispatched('contact-deleted');

    expect(OrganizationRelationship::query()->find($relationshipId))->toBeNull();
});

test('bulk deletion deduplicates the selected ids', function () {
    $organization = Organization::factory()->create();

    actingAsMember($organization, Role::Admin);

    $first = contactIndividual($organization, ['name' => 'Bulk One']);
    $second = contactIndividual($organization, ['name' => 'Bulk Two']);

    $ids = [
        contactRelationshipId($organization, $first),
        contactRelationshipId($organization, $second),
    ];

    expect(app(DeleteContact::class)->handleMany($organization, [...$ids, ...$ids]))->toBe(2);
    expect(OrganizationRelationship::query()->whereKey($ids)->exists())->toBeFalse();
});

test('a contact whose person was already deleted is still deletable', function () {
    $organization = Organization::factory()->create();

    actingAsMember($organization, Role::Owner);

    $person = contactIndividual($organization, ['name' => 'Orphan Contact']);
    $relationshipId = contactRelationshipId($organization, $person);

    $person->delete();

    expect(app(DeleteContact::class)->handle($organization, $relationshipId))->toBeTrue()
        ->and(OrganizationRelationship::query()->whereKey($relationshipId)->exists())->toBeFalse()
        ->and(Person::withTrashed()->find($person->getKey())?->trashed())->toBeTrue();
});

test('deleting one imported duplicate keeps the other contact and the entity', function () {
    $organization = Organization::factory()->create();

    actingAsMember($organization, Role::Admin);

    $person = contactIndividual($organization, ['name' => 'Duplicate Import']);
    $organization->personCounterparties(OrganizationRelationshipType::Supplier)->attach($person, [
        'type' => OrganizationRelationshipType::Supplier,
    ]);

    $customerRelationshipId = (int) OrganizationRelationship::query()
        ->forOrganization($organization)
        ->forStakeholder($person, OrganizationRelationshipType::Customer)
        ->value('id');

    app(DeleteContact::class)->handle($organization, $customerRelationshipId);

    expect(Person::withTrashed()->find($person->getKey())?->trashed())->toBeFalse();
    expect(OrganizationRelationship::query()
        ->forOrganization($organization)
        ->forStakeholder($person, OrganizationRelationshipType::Supplier)
        ->exists())->toBeTrue();
});

test('deleting an individual contact keeps a user-linked person', function () {
    $organization = Organization::factory()->create();

    actingAsMember($organization, Role::Admin);

    $person = contactIndividual($organization, ['name' => 'User Linked']);
    $person->update(['user_id' => User::factory()->withoutProfile()->create()->getKey()]);

    app(DeleteContact::class)->handle($organization, contactRelationshipId($organization, $person));

    expect(Person::withTrashed()->find($person->getKey())?->trashed())->toBeFalse();
});

test('deleting an individual contact keeps a person the tenant uses as its primary contact', function () {
    $organization = Organization::factory()->create();

    actingAsMember($organization, Role::Admin);

    $person = contactIndividual($organization, ['name' => 'Tenant Primary Contact']);
    $organization->update(['contact_id' => $person->getKey()]);

    app(DeleteContact::class)->handle($organization, contactRelationshipId($organization, $person));

    expect(Person::withTrashed()->find($person->getKey())?->trashed())->toBeFalse();
    expect($organization->fresh()?->contact_id)->toBe($person->getKey());
});

test('deleting an organization contact keeps it when its contact person is used elsewhere', function () {
    $organization = Organization::factory()->create();

    actingAsMember($organization, Role::Admin);

    $contact = contactOrganization($organization, ['name' => 'Referenced Person Org']);
    $contactPerson = $contact->primaryContact;

    Organization::factory()->create(['contact_id' => $contactPerson?->getKey()]);

    app(DeleteContact::class)->handle($organization, contactRelationshipId($organization, $contact));

    expect(Organization::withTrashed()->find($contact->getKey())?->trashed())->toBeFalse();
    expect(Person::withTrashed()->find($contactPerson?->getKey())?->trashed())->toBeFalse();
});

test('deleting an organization contact keeps it when the organization owns relationships', function () {
    $organization = Organization::factory()->create();

    actingAsMember($organization, Role::Admin);

    $contact = contactOrganization($organization, ['name' => 'Relationship Owner']);
    $contact->members()->attach(Person::factory()->withoutCredential()->create(), [
        'type' => OrganizationRelationshipType::Member,
        'start_date' => now(),
    ]);

    app(DeleteContact::class)->handle($organization, contactRelationshipId($organization, $contact));

    expect(Organization::withTrashed()->find($contact->getKey())?->trashed())->toBeFalse();
});

test('bulk deletion rolls back when one contact cannot be resolved', function () {
    $organization = Organization::factory()->create();

    actingAsMember($organization, Role::Admin);

    $contact = contactIndividual($organization, ['name' => 'Rollback Contact']);
    $relationshipId = contactRelationshipId($organization, $contact);

    expect(fn () => app(DeleteContact::class)->handleMany($organization, [$relationshipId, 999999]))
        ->toThrow(ModelNotFoundException::class);

    expect(OrganizationRelationship::query()->find($relationshipId))->not->toBeNull();
});

test('deleting an organization contact created from the contact form removes the organization', function () {
    $organization = Organization::factory()->create();

    actingAsMember($organization, Role::Admin);

    $contact = app(CreateContact::class)->handle($organization, [
        'type' => 'organization',
        'name' => 'Form Created Org',
        'contact_name' => 'Form Contact',
        'role' => OrganizationRelationshipType::Customer,
    ]);

    app(DeleteContact::class)->handle($organization, contactRelationshipId($organization, $contact));

    expect(Organization::withTrashed()->find($contact->getKey())?->trashed())->toBeTrue();
});

test('a contact is deleted from the confirmation modal', function () {
    $organization = Organization::factory()->create();

    actingAsMember($organization, Role::Admin);

    $person = contactIndividual($organization, ['name' => 'Delete Me']);
    $relationshipId = contactRelationshipId($organization, $person);

    Livewire::test(DeleteContactModal::class)
        ->call('confirm', $relationshipId)
        ->call('delete')
        ->assertDispatched('contact-deleted');

    expect(OrganizationRelationship::query()->find($relationshipId))->toBeNull();
});

test('selected contacts are deleted from the confirmation modal', function () {
    $organization = Organization::factory()->create();

    actingAsMember($organization, Role::Admin);

    $person = contactIndividual($organization, ['name' => 'Delete Me Too']);
    $relationshipId = contactRelationshipId($organization, $person);

    Livewire::test(DeleteContactsModal::class)
        ->call('confirm', [$relationshipId])
        ->call('delete')
        ->assertDispatched('contact-deleted');

    expect(OrganizationRelationship::query()->find($relationshipId))->toBeNull();
});

test('contact deletion is blocked when the workspace disables it', function () {
    $organization = Organization::factory()->create();

    actingAsMember($organization, Role::Admin);

    $person = contactIndividual($organization, ['name' => 'Keep Me']);
    $relationshipId = contactRelationshipId($organization, $person);

    app(ToggleFeature::class)->deactivate($organization, Feature::ContactDeletion);

    Livewire::test(DeleteContactModal::class)
        ->call('confirm', $relationshipId)
        ->call('delete')
        ->assertForbidden();

    Livewire::test(DeleteContactsModal::class)
        ->set('ids', [$relationshipId])
        ->call('delete')
        ->assertForbidden();

    expect(OrganizationRelationship::query()->find($relationshipId))->not->toBeNull();
});

test('the contact view hides deletion controls when the workspace disables it', function () {
    $organization = Organization::factory()->create();

    actingAsMember($organization, Role::Admin);

    $person = contactIndividual($organization, ['name' => 'Keep Me']);
    contactRelationshipId($organization, $person);

    app(ToggleFeature::class)->deactivate($organization, Feature::ContactDeletion);

    get(route('contacts.index'))
        ->assertOk()
        ->assertDontSeeHtml('confirmDelete(')
        ->assertDontSeeHtml('confirmDeleteSelected')
        ->assertDontSee(__('Select all contacts'));
});

test('permanently deleting an entity removes its contact details', function () {
    $owner = Organization::factory()->create();

    $contact = contactOrganization($owner, ['name' => 'Purge Me']);
    $contact->contactDetails()->create(['type' => ContactDetailType::Email, 'value' => 'purge@acme.test']);

    $contactPerson = $contact->primaryContact;
    $contactPerson?->contactDetails()->create(['type' => ContactDetailType::Phone, 'value' => '0812 111']);

    $contact->forceDelete();

    expect(ContactDetail::query()
        ->where('contactable_type', Organization::class)
        ->where('contactable_id', $contact->getKey())
        ->exists())->toBeFalse()
        ->and(ContactDetail::query()
            ->where('contactable_type', Person::class)
            ->where('contactable_id', $contactPerson?->getKey())
            ->exists())->toBeTrue();
});

test('a rejected person force delete never touches its contact details', function () {
    $person = Person::factory()->create();
    Organization::factory()->create(['contact_id' => $person->getKey()]);

    $person->contactDetails()->create([
        'type' => ContactDetailType::Email,
        'value' => 'keep@acme.test',
    ]);

    $detailDeletes = [];

    DB::listen(function (QueryExecuted $query) use (&$detailDeletes): void {
        if (str_starts_with(ltrim($query->sql), 'delete') && str_contains($query->sql, 'contact_details')) {
            $detailDeletes[] = $query->sql;
        }
    });

    // Wrap in a savepoint so the failed delete does not abort the test transaction.
    try {
        DB::transaction(fn () => $person->forceDelete());
    } catch (QueryException) {
        // The restrictive contact_id foreign key rejects the delete.
    }

    expect($detailDeletes)->toBe([])
        ->and(ContactDetail::query()
            ->where('contactable_type', Person::class)
            ->where('contactable_id', $person->getKey())
            ->exists())->toBeTrue();
});
