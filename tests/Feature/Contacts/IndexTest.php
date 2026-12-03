<?php

declare(strict_types=1);

use App\Enums\OrganizationRelationshipType;
use App\Enums\Role;
use App\Livewire\Contacts\Index;
use App\Livewire\Contacts\Partials\DeleteContactModal;
use App\Livewire\Contacts\Partials\DeleteContactsModal;
use App\Models\Organization;
use App\Models\OrganizationRelationship;
use App\Models\Person;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

uses(RefreshDatabase::class);

test('guests are redirected from the contacts page', function () {
    get(route('contacts.index'))->assertRedirect(route('login'));
});

test('the contacts page lists only the current organization external contacts', function () {
    $organization = Organization::factory()->create();

    actingAsMember($organization, Role::Owner);

    contactOrganization($organization, ['name' => 'Inside Org']);
    contactIndividual($organization, ['name' => 'Inside Person']);
    contactOrganization(Organization::factory()->create(), ['name' => 'Outside Org']);
    User::factory()->asMemberOf($organization)->create(['name' => 'Inside Member']);

    $subsidiary = Organization::factory()->create(['name' => 'Inside Subsidiary']);
    $organization->subsidiaries()->attach($subsidiary, ['type' => OrganizationRelationshipType::Subsidiary]);

    get(route('contacts.index'))
        ->assertOk()
        ->assertSee('Inside Org')
        ->assertSee('Inside Person')
        ->assertDontSee('Outside Org')
        ->assertDontSee('Inside Member')
        ->assertDontSee('Inside Subsidiary');
});

test('a deleted person tombstone remains in the contact list', function () {
    $organization = Organization::factory()->create();

    actingAsMember($organization, Role::Owner);

    $contact = contactIndividual($organization, ['name' => 'Deleted Contact']);
    $contact->delete();

    $relationshipId = contactRelationshipId($organization, $contact);

    Livewire::test(Index::class)
        ->assertSee('Deleted Contact')
        ->assertSee(__('Deleted'))
        ->call('editContact', $relationshipId)
        ->assertForbidden();

    get(route('contacts.view', ['stakeholder' => $contact]))
        ->assertOk()
        ->assertSee(__('This contact has been deleted.'));
});

test('a deleted organization tombstone remains in the contact list', function () {
    $organization = Organization::factory()->create();

    actingAsMember($organization, Role::Owner);

    $contact = contactOrganization($organization, ['name' => 'Deleted Org']);
    $contact->delete();

    $relationshipId = contactRelationshipId($organization, $contact);

    Livewire::test(Index::class)
        ->assertSee('Deleted Org')
        ->assertSee(__('Deleted'))
        ->call('editContact', $relationshipId)
        ->assertForbidden();

    get(route('contacts.view', ['stakeholder' => $contact->uuid]))
        ->assertOk()
        ->assertSee(__('This organization has been deleted.'));
});

test('organization rows show their contact person and individuals show a dash', function () {
    $organization = Organization::factory()->create();

    actingAsMember($organization, Role::Owner);

    $contactPerson = Person::factory()->withoutCredential()->create(['name' => 'Nara Hubung']);
    $contact = Organization::factory()->create([
        'contact_id' => $contactPerson->getKey(),
        'name' => 'Acme Org',
    ]);
    $organization->organizationCounterparties()->attach($contact, ['type' => OrganizationRelationshipType::Customer]);

    contactIndividual($organization, ['name' => 'Solo Person']);

    Livewire::test(Index::class)
        ->assertSee('Nara Hubung')
        ->assertSee('Acme Org')
        ->assertSee('Solo Person');
});

test('rows navigate to the contact view page on click', function () {
    $organization = Organization::factory()->create();

    actingAsMember($organization, Role::Owner);

    $contact = contactIndividual($organization);

    $html = Livewire::test(Index::class)->html();

    expect($html)
        ->toContain("window.Livewire.navigate('".route('contacts.view', ['stakeholder' => $contact])."')")
        ->not->toContain("\$wire.dispatch('edit-contact'");
});

test('the contacts table shows the tenant code', function () {
    $organization = Organization::factory()->create();

    actingAsMember($organization, Role::Owner);

    $contact = contactIndividual($organization, ['name' => 'Coded Contact']);
    $relationshipId = contactRelationshipId($organization, $contact);

    OrganizationRelationship::query()->whereKey($relationshipId)->update(['code' => 'CT-42']);

    Livewire::test(Index::class)
        ->assertSee('Coded Contact')
        ->assertSee('CT-42');
});

test('contacts are paginated', function () {
    $organization = Organization::factory()->create();

    actingAsMember($organization, Role::Owner);

    Person::factory()->count(11)->withoutCredential()->create();

    foreach (Person::query()->latest('id')->take(11)->get() as $person) {
        $organization->personCounterparties()->attach($person, ['type' => OrganizationRelationshipType::Customer]);
    }

    Livewire::test(Index::class)
        ->assertViewHas('contacts', fn ($contacts) => $contacts->count() === 10 && $contacts->total() === 11)
        ->call('gotoPage', 2)
        ->assertViewHas('contacts', fn ($contacts) => $contacts->count() === 1);
});

test('contacts are ordered by the stakeholder created_at date descending', function () {
    $organization = Organization::factory()->create();

    actingAsMember($organization, Role::Owner);

    $older = contactIndividual($organization, ['name' => 'Older Contact']);
    $older->forceFill(['created_at' => now()->subDay()])->saveQuietly();

    contactIndividual($organization, ['name' => 'Newer Contact']);

    Livewire::test(Index::class)
        ->assertViewHas('contacts', function ($contacts): bool {
            $names = $contacts->getCollection()
                ->map(fn (OrganizationRelationship $contact): ?string => $contact->stakeholder?->name)
                ->all();

            return $names === ['Newer Contact', 'Older Contact'];
        });
});

test('contacts can be sorted by the stakeholder created_at date ascending', function () {
    $organization = Organization::factory()->create();

    actingAsMember($organization, Role::Owner);

    $older = contactIndividual($organization, ['name' => 'Older Contact']);
    $older->forceFill(['created_at' => now()->subDay()])->saveQuietly();

    contactIndividual($organization, ['name' => 'Newer Contact']);

    Livewire::test(Index::class)
        ->call('sortByRegisteredAt')
        ->assertViewHas('contacts', function ($contacts): bool {
            $names = $contacts->getCollection()
                ->map(fn (OrganizationRelationship $contact): ?string => $contact->stakeholder?->name)
                ->all();

            return $names === ['Older Contact', 'Newer Contact'];
        });
});

test('contacts can be filtered by type', function () {
    $organization = Organization::factory()->create();

    actingAsMember($organization, Role::Owner);

    contactOrganization($organization, ['name' => 'Buyer Org'], OrganizationRelationshipType::Customer);
    contactOrganization($organization, ['name' => 'Supplier Org'], OrganizationRelationshipType::Supplier);

    Livewire::test(Index::class)
        ->set('type', 'customer')
        ->assertSee('Buyer Org')
        ->assertDontSee('Supplier Org');
});

test('contacts can be filtered by status', function () {
    $organization = Organization::factory()->create();

    actingAsMember($organization, Role::Owner);

    contactIndividual($organization, ['name' => 'Active Person']);

    $scheduled = contactIndividual($organization, ['name' => 'Scheduled Person']);
    $organization->personCounterparties()->updateExistingPivot($scheduled->getKey(), [
        'start_date' => now()->addWeek()->toDateString(),
    ]);

    $expired = contactIndividual($organization, ['name' => 'Expired Person']);
    $organization->personCounterparties()->updateExistingPivot($expired->getKey(), [
        'start_date' => now()->subMonth()->toDateString(),
        'finish_date' => now()->subDay()->toDateString(),
    ]);

    Livewire::test(Index::class)
        ->set('status', 'scheduled')
        ->assertSee('Scheduled Person')
        ->assertDontSee('Active Person')
        ->assertDontSee('Expired Person');
});

test('contacts can be filtered by kind', function () {
    $organization = Organization::factory()->create();

    actingAsMember($organization, Role::Owner);

    contactOrganization($organization, ['name' => 'Acme Org']);
    contactIndividual($organization, ['name' => 'Solo Person']);

    Livewire::test(Index::class)
        ->set('kind', 'organization')
        ->assertSee('Acme Org')
        ->assertDontSee('Solo Person');
});

test('contacts can be filtered by registration date', function () {
    $organization = Organization::factory()->create();

    actingAsMember($organization, Role::Owner);

    $older = contactIndividual($organization, ['name' => 'Older Contact']);
    $older->forceFill(['created_at' => '2026-01-01 10:00:00'])->saveQuietly();

    contactIndividual($organization, ['name' => 'Newer Contact']);

    Livewire::test(Index::class)
        ->set('registeredRange', ['start' => '2026-01-15', 'end' => null])
        ->assertSee('Newer Contact')
        ->assertDontSee('Older Contact');
});

test('filters and search combine with and semantics', function () {
    $organization = Organization::factory()->create();

    actingAsMember($organization, Role::Owner);

    contactOrganization($organization, ['name' => 'Farah Trading'], OrganizationRelationshipType::Customer);
    contactOrganization($organization, ['name' => 'Farah Supplies'], OrganizationRelationshipType::Supplier);
    contactOrganization($organization, ['name' => 'Acme Trading'], OrganizationRelationshipType::Customer);
    contactIndividual($organization, ['name' => 'Farah Person']);

    $expired = contactOrganization($organization, ['name' => 'Farah Expired'], OrganizationRelationshipType::Customer);
    $organization->organizationCounterparties()->updateExistingPivot($expired->getKey(), [
        'start_date' => now()->subMonth()->toDateString(),
        'finish_date' => now()->subDay()->toDateString(),
    ]);

    Livewire::test(Index::class)
        ->set('type', 'customer')
        ->set('status', 'active')
        ->set('kind', 'organization')
        ->set('search', 'Farah')
        ->assertViewHas('contacts', fn ($contacts): bool => $contacts->getCollection()
            ->map(fn (OrganizationRelationship $contact): ?string => $contact->stakeholder?->name)
            ->all() === ['Farah Trading']);
});

test('changing a filter from a later page resets pagination and the selection', function () {
    $organization = Organization::factory()->create();

    actingAsMember($organization, Role::Owner);

    $people = [];

    foreach (range(1, 11) as $index) {
        $people[] = contactIndividual($organization, ['name' => "Contact {$index}"]);
    }

    $contactId = contactRelationshipId($organization, $people[0]);

    Livewire::test(Index::class)
        ->call('gotoPage', 2)
        ->set('selected', [$contactId])
        ->assertSet('selected', [$contactId])
        ->set('status', 'active')
        ->assertSet('selected', [])
        ->assertSet('paginators.page', 1);
});

test('clearing filters restores the excluded contacts', function () {
    $organization = Organization::factory()->create();

    actingAsMember($organization, Role::Owner);

    contactOrganization($organization, ['name' => 'Customer Co'], OrganizationRelationshipType::Customer);
    contactOrganization($organization, ['name' => 'Supplier Co'], OrganizationRelationshipType::Supplier);

    Livewire::test(Index::class)
        ->set('type', 'customer')
        ->assertSee('Customer Co')
        ->assertDontSee('Supplier Co')
        ->set('type', null)
        ->assertSee('Customer Co')
        ->assertSee('Supplier Co');
});

test('the registration date filter includes both boundary days', function () {
    $organization = Organization::factory()->create();

    actingAsMember($organization, Role::Owner);

    $onDay = contactIndividual($organization, ['name' => 'On Day']);
    $onDay->forceFill(['created_at' => '2026-01-15 10:00:00'])->saveQuietly();

    $nextDay = contactIndividual($organization, ['name' => 'Next Day']);
    $nextDay->forceFill(['created_at' => '2026-01-16 10:00:00'])->saveQuietly();

    Livewire::test(Index::class)
        ->set('registeredRange', ['start' => '2026-01-15', 'end' => '2026-01-15'])
        ->assertSee('On Day')
        ->assertDontSee('Next Day');
});

test('the registration date filter follows the user timezone', function () {
    $organization = Organization::factory()->create();

    $owner = actingAsMember($organization, Role::Owner);
    $owner->timezone = 'Asia/Jakarta';
    $owner->save();

    $contact = contactIndividual($organization, ['name' => 'Near Midnight']);
    $contact->forceFill(['created_at' => '2026-01-14 18:30:00'])->saveQuietly();

    Livewire::test(Index::class)
        ->set('registeredRange', ['start' => '2026-01-15', 'end' => '2026-01-15'])
        ->assertSee('Near Midnight')
        ->set('registeredRange', ['start' => '2026-01-14', 'end' => '2026-01-14'])
        ->assertDontSee('Near Midnight');
});

test('the contacts search matches contact and contact person names', function () {
    $organization = Organization::factory()->create();

    actingAsMember($organization, Role::Owner);

    $contactPerson = Person::factory()->withoutCredential()->create(['name' => 'Unique Nara']);
    $acme = Organization::factory()->create([
        'contact_id' => $contactPerson->getKey(),
        'name' => 'Acme Corp',
    ]);
    $organization->organizationCounterparties()->attach($acme, ['type' => OrganizationRelationshipType::Customer]);
    contactIndividual($organization, ['name' => 'Beta Person']);

    Livewire::test(Index::class)
        ->set('search', 'acme')
        ->assertSee('Acme Corp')
        ->assertDontSee('Beta Person')
        ->set('search', 'Beta')
        ->assertSee('Beta Person')
        ->assertDontSee('Acme Corp')
        ->set('search', 'Unique Nara')
        ->assertSee('Acme Corp')
        ->assertDontSee('Beta Person')
        ->set('search', '')
        ->assertSee('Acme Corp')
        ->assertSee('Beta Person');
});

test('the contacts search stays within the current tenant', function () {
    $organization = Organization::factory()->create();

    actingAsMember($organization, Role::Owner);

    contactIndividual($organization, ['name' => 'Tenant Contact']);
    contactIndividual(Organization::factory()->create(), ['name' => 'Foreign Contact']);

    Livewire::test(Index::class)
        ->set('search', 'Contact')
        ->assertSee('Tenant Contact')
        ->assertDontSee('Foreign Contact');
});

test('changing the search resets the page and selection', function () {
    $organization = Organization::factory()->create();

    actingAsMember($organization, Role::Owner);

    contactIndividual($organization, ['name' => 'One']);
    contactIndividual($organization, ['name' => 'Two']);

    Livewire::test(Index::class)
        ->set('selected', [1])
        ->set('search', 'One')
        ->assertSet('selected', [])
        ->assertSet('allSelected', false)
        ->assertSet('someSelected', false);
});

test('a plain member cannot create, update or delete contacts', function () {
    $organization = Organization::factory()->create();

    actingAsMember($organization, Role::Member);

    $contact = contactIndividual($organization, ['name' => 'Protected Contact']);
    $contactId = OrganizationRelationship::query()
        ->forOrganization($organization)
        ->forStakeholder($contact)
        ->externals()
        ->value('id');

    Livewire::test(Index::class)
        ->call('createContact')
        ->assertForbidden();

    Livewire::test(DeleteContactModal::class)
        ->call('confirm', $contactId)
        ->assertSet('contactId', $contactId)
        ->call('delete')
        ->assertForbidden();

    Livewire::test(DeleteContactsModal::class)
        ->call('delete')
        ->assertForbidden();

    Livewire::test(Index::class)
        ->assertDontSee(__('Select all contacts'));

    expect(OrganizationRelationship::query()->forStakeholder($contact)->exists())->toBeTrue();
});

test('a plain member can open a contact view page', function () {
    $organization = Organization::factory()->create();

    actingAsMember($organization, Role::Member);

    $contact = contactIndividual($organization, ['name' => 'Readable Contact']);

    get(route('contacts.view', ['stakeholder' => $contact]))
        ->assertOk()
        ->assertSee('Readable Contact');
});

test('a user without an organization sees the empty state', function () {
    actingAs(User::factory()->create());

    get(route('contacts.index'))
        ->assertOk()
        ->assertSee(__('You are not a member of any organization.'));
});

test('refreshing after an edit clears a stale selection', function () {
    $organization = Organization::factory()->create();

    actingAsMember($organization, Role::Owner);

    $contact = contactIndividual($organization, ['name' => 'Selected Contact']);
    $relationshipId = contactRelationshipId($organization, $contact);

    $component = Livewire::test(Index::class)
        ->set('search', 'Selected')
        ->set('selected', [$relationshipId]);

    $contact->update(['name' => 'Renamed Contact']);

    $component
        ->call('refreshContacts')
        ->assertSet('selected', [])
        ->assertSet('allSelected', false)
        ->assertSet('someSelected', false);
});

test('select all toggles the current page rows', function () {
    $organization = Organization::factory()->create();

    actingAsMember($organization, Role::Owner);

    contactIndividual($organization, ['name' => 'First']);
    contactIndividual($organization, ['name' => 'Second']);
    $ids = OrganizationRelationship::query()
        ->forOrganization($organization)
        ->externals()
        ->pluck('id')
        ->all();

    Livewire::test(Index::class)
        ->call('toggleSelectAll')
        ->assertSet('allSelected', true)
        ->assertSet('someSelected', false)
        ->assertSet('selected', fn ($selected): bool => collect($selected)->sort()->values()->all() === collect($ids)->sort()->values()->all())
        ->call('toggleSelectAll')
        ->assertSet('selected', [])
        ->assertSet('allSelected', false);
});
