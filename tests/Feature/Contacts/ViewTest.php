<?php

declare(strict_types=1);

use App\Actions\Memberships\CreateMember;
use App\Actions\Tenancies\ToggleFeature;
use App\Enums\ContactDetailType;
use App\Enums\Feature;
use App\Enums\Gender;
use App\Enums\OrganizationRelationshipType;
use App\Enums\Role;
use App\Livewire\Contacts\Form;
use App\Livewire\Contacts\Partials\DeleteContactModal;
use App\Livewire\Contacts\View as ContactView;
use App\Models\Organization;
use App\Models\OrganizationRelationship;
use App\Models\Person;
use App\Support\CurrentOrganization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

use function Pest\Laravel\get;

uses(RefreshDatabase::class);

test('the contact view page renders the contact information', function () {
    $organization = Organization::factory()->create();

    actingAsMember($organization, Role::Member);

    $contactPerson = Person::factory()->withoutCredential()->create([
        'name' => 'View Contact Person',
        'gender' => 'F',
        'summary' => 'Person summary',
    ]);
    $contact = Organization::factory()->create([
        'contact_id' => $contactPerson->getKey(),
        'name' => 'Acme View',
        'summary' => 'Contact summary',
    ]);
    $organization->organizationCounterparties()->attach($contact, ['type' => OrganizationRelationshipType::Supplier]);

    OrganizationRelationship::query()
        ->forOrganization($organization)
        ->forStakeholder($contact)
        ->update(['code' => 'VIEW-1', 'start_date' => '2026-01-01']);

    get(route('contacts.view', ['stakeholder' => $contact]))
        ->assertOk()
        ->assertSee('Acme View')
        ->assertSee('VIEW-1')
        ->assertSee(OrganizationRelationshipType::Supplier->label())
        ->assertSee('View Contact Person')
        ->assertSee('Contact summary');
});

test('a manager can open the edit form from the contact view', function () {
    $organization = Organization::factory()->create();

    actingAsMember($organization, Role::Admin);

    $contact = contactOrganization($organization, ['name' => 'Editable Contact']);

    Livewire::test(ContactView::class, ['stakeholder' => $contact->uuid])
        ->assertSee(__('Edit contact'))
        ->assertSeeLivewire(Form::class)
        ->call('openEdit')
        ->assertDispatched('edit-contact', contactId: contactRelationshipId($organization, $contact));
});

test('a plain member cannot see the contact edit action', function () {
    $organization = Organization::factory()->create();

    actingAsMember($organization, Role::Member);

    $contact = contactOrganization($organization, ['name' => 'Read Only Contact']);

    Livewire::test(ContactView::class, ['stakeholder' => $contact->uuid])
        ->assertDontSee(__('Edit contact'))
        ->assertDontSee(__('Delete contact'))
        ->assertDontSeeLivewire(Form::class)
        ->assertDontSeeLivewire(DeleteContactModal::class);
});

test('a manager can open the delete confirmation from the contact view', function () {
    $organization = Organization::factory()->create();

    actingAsMember($organization, Role::Admin);

    $contact = contactOrganization($organization, ['name' => 'Removable Contact']);

    Livewire::test(ContactView::class, ['stakeholder' => $contact->uuid])
        ->assertSee(__('Delete contact'))
        ->assertSeeLivewire(DeleteContactModal::class)
        ->call('confirmDelete')
        ->assertDispatched('delete-contact', contactId: contactRelationshipId($organization, $contact));
});

test('the contact view redirects after the contact is deleted', function () {
    $organization = Organization::factory()->create();

    actingAsMember($organization, Role::Admin);

    $contact = contactOrganization($organization, ['name' => 'Deleted From View']);

    Livewire::test(ContactView::class, ['stakeholder' => $contact->uuid])
        ->dispatch('contact-deleted')
        ->assertRedirect(route('contacts.index'));
});

test('a deleted contact cannot be edited', function () {
    $organization = Organization::factory()->create();

    actingAsMember($organization, Role::Owner);

    $contact = contactOrganization($organization, ['name' => 'Deleted Contact']);
    $contact->delete();

    Livewire::test(ContactView::class, ['stakeholder' => $contact->uuid])
        ->assertDontSee(__('Edit contact'))
        ->assertDontSee(__('Delete contact'))
        ->assertDontSeeLivewire(Form::class)
        ->assertDontSeeLivewire(DeleteContactModal::class);
});

test('the contact view refreshes after an edit', function () {
    $organization = Organization::factory()->create();

    actingAsMember($organization, Role::Admin);

    $contact = contactOrganization($organization, ['name' => 'Original Contact']);

    $component = Livewire::test(ContactView::class, ['stakeholder' => $contact->uuid]);

    $contact->forceFill(['name' => 'Renamed Contact'])->saveQuietly();

    $component->dispatch('contact-updated')
        ->assertSee('Renamed Contact');
});

test('the contact view page shows an individual gender', function () {
    $organization = Organization::factory()->create();

    actingAsMember($organization, Role::Member);

    app(ToggleFeature::class)->activate($organization, Feature::ContactGender);

    $person = contactIndividual($organization, [
        'name' => 'Gendered Individual',
        'gender' => Gender::Female,
    ]);

    get(route('contacts.view', ['stakeholder' => $person]))
        ->assertOk()
        ->assertSee(__('Female'));
});

test('the contact view page hides the gender when the feature is off', function () {
    $organization = Organization::factory()->create();

    actingAsMember($organization, Role::Member);

    $person = contactIndividual($organization, [
        'name' => 'Ungendered Individual',
        'gender' => Gender::Female,
    ]);

    get(route('contacts.view', ['stakeholder' => $person]))
        ->assertOk()
        ->assertDontSee(__('Gender'))
        ->assertDontSee(__('Female'));
});

test('a contact from another organization is not found', function () {
    $organization = Organization::factory()->create();

    actingAsMember($organization, Role::Owner);

    $foreign = contactIndividual(Organization::factory()->create(), ['name' => 'Foreign Contact']);

    get(route('contacts.view', ['stakeholder' => $foreign]))->assertNotFound();
});

test('a non-external relationship is not found', function () {
    $organization = Organization::factory()->create();

    actingAsMember($organization, Role::Owner);

    $member = Person::factory()->withoutCredential()->create(['name' => 'Member Person']);
    $organization->members()->attach($member, [
        'type' => OrganizationRelationshipType::Member,
        'start_date' => now(),
    ]);

    get(route('contacts.view', ['stakeholder' => $member]))->assertNotFound();
});

test('a deleted person tombstone remains viewable', function () {
    $organization = Organization::factory()->create();

    actingAsMember($organization, Role::Owner);

    $contact = contactIndividual($organization, ['name' => 'Deleted View']);
    $contact->delete();

    get(route('contacts.view', ['stakeholder' => $contact]))
        ->assertOk()
        ->assertSee('Deleted View')
        ->assertSee(__('Deleted'))
        ->assertSee(__('This contact has been deleted.'));
});

test('the contact view displays the email and phone', function () {
    $organization = Organization::factory()->create();

    actingAsMember($organization, Role::Member);

    $contact = contactIndividual($organization, ['name' => 'Detail Individual']);
    $contact->contactDetails()->createMany([
        ['type' => ContactDetailType::Email, 'value' => 'detail@acme.test'],
        ['type' => ContactDetailType::Phone, 'value' => '0812 999'],
    ]);

    get(route('contacts.view', ['stakeholder' => $contact]))
        ->assertOk()
        ->assertSee('detail@acme.test')
        ->assertSee('0812 999');
});

test('a removed member cannot refresh the contact view', function () {
    $organization = Organization::factory()->create();
    $member = actingAsMember($organization, Role::Member);
    $contact = contactIndividual($organization);

    $component = Livewire::test(ContactView::class, ['stakeholder' => $contact->uuid]);

    $organization->members()->detach($member->person->getKey());

    $component->call('$refresh')->assertForbidden();
});

test('a contact from another workspace is not found after switching organizations', function () {
    $first = Organization::factory()->create();
    $second = Organization::factory()->create();

    $user = actingAsMember($first, Role::Member);
    app(CreateMember::class)->attach($second, $user->person, startDate: now(), role: Role::Member);

    $contact = Person::factory()->withoutCredential()->create();

    foreach ([$first, $second] as $organization) {
        $organization->personCounterparties(OrganizationRelationshipType::Customer)->attach($contact, [
            'type' => OrganizationRelationshipType::Customer,
            'start_date' => now(),
        ]);
    }

    $component = Livewire::test(ContactView::class, ['stakeholder' => $contact->uuid]);

    session([CurrentOrganization::SESSION_KEY => $second->getKey()]);

    $component->call('$refresh')->assertNotFound();
});
