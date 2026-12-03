<?php

declare(strict_types=1);

use App\Actions\Memberships\RemoveMember;
use App\Actions\Tenancies\ToggleFeature;
use App\Enums\ContactDetailType;
use App\Enums\Feature;
use App\Enums\Gender;
use App\Enums\Role;
use App\Livewire\Members\Form;
use App\Livewire\Members\Partials\RemoveMemberModal;
use App\Livewire\Members\Partials\RoleModal;
use App\Livewire\Members\View as MemberView;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

use function Pest\Laravel\get;

uses(RefreshDatabase::class);

test('a member can be viewed by uuid', function () {
    $organization = Organization::factory()->create();

    actingAsMember($organization, Role::Owner);

    $member = User::factory()->asMemberOf($organization)->create(['name' => 'Viewable Member']);

    get(route('members.show', $member->person))
        ->assertOk()
        ->assertSee('Viewable Member');
});

test('a member from another organization is not found', function () {
    $organization = Organization::factory()->create();

    actingAsMember($organization, Role::Owner);

    $outside = User::factory()->asMemberOf(Organization::factory())->create();

    get(route('members.show', $outside->person))->assertNotFound();
});

test('the member detail page shows the membership role', function () {
    $organization = Organization::factory()->create();

    actingAsMember($organization, Role::Owner);

    $member = User::factory()->asMemberOf($organization, Role::Admin)->create(['name' => 'Detail Member']);

    get(route('members.show', $member->person))
        ->assertOk()
        ->assertSee('Detail Member')
        ->assertSee(__('Admin'));
});

test('a manager can edit, change the role, and remove a member from the view', function () {
    $organization = Organization::factory()->create();

    actingAsMember($organization, Role::Owner);

    $member = User::factory()->asMemberOf($organization, Role::Member)->create();

    Livewire::test(MemberView::class, ['person' => $member->person])
        ->assertSee(__('Edit member'))
        ->assertSee(__('Promote admin'))
        ->assertSee(__('Remove member'))
        ->assertSeeLivewire(Form::class)
        ->assertSeeLivewire(RoleModal::class)
        ->assertSeeLivewire(RemoveMemberModal::class)
        ->call('openEdit')
        ->assertDispatched('edit-member', personId: $member->person->getKey())
        ->call('confirmPromote')
        ->assertDispatched('open-role-modal', personId: $member->person->getKey(), role: Role::Admin->value)
        ->call('confirmDelete')
        ->assertDispatched('remove-member', personId: $member->person->getKey());
});

test('the member view hides actions on your own profile', function () {
    $organization = Organization::factory()->create();

    $actor = actingAsMember($organization, Role::Owner);

    Livewire::test(MemberView::class, ['person' => $actor->person])
        ->assertDontSee(__('Edit member'))
        ->assertDontSeeLivewire(Form::class);
});

test('the member view redirects after the member is removed', function () {
    $organization = Organization::factory()->create();

    actingAsMember($organization, Role::Owner);

    $member = User::factory()->asMemberOf($organization)->create();

    Livewire::test(MemberView::class, ['person' => $member->person])
        ->dispatch('member-removed')
        ->assertRedirect(route('members.index'));
});

test('the member view shows gender when the workspace enables it', function () {
    $organization = Organization::factory()->create();

    actingAsMember($organization, Role::Owner);

    app(ToggleFeature::class)->activate($organization, Feature::ContactGender);

    $member = User::factory()->asMemberOf($organization, Role::Member)->create();
    $member->person->update(['gender' => Gender::Female]);

    get(route('members.show', $member->person))
        ->assertOk()
        ->assertSee(__('Gender'))
        ->assertSee(__('Female'));
});

test('the member page stops rendering once the membership is removed', function () {
    $organization = Organization::factory()->create();

    $actor = actingAsMember($organization, Role::Owner);

    $person = User::factory()->asMemberOf($organization)->create()->person;

    $component = Livewire::test(MemberView::class, ['person' => $person]);

    app(RemoveMember::class)->handle($organization, $person, $actor);

    $component->call('confirmPromote')->assertStatus(404);
});

test('the member view displays contact details', function () {
    $organization = Organization::factory()->create();

    actingAsMember($organization, Role::Owner);

    $member = User::factory()->asMemberOf($organization)->create(['name' => 'Contactable Member']);
    $member->person->contactDetails()->createMany([
        ['type' => ContactDetailType::Email, 'value' => 'reach@example.test'],
        ['type' => ContactDetailType::Phone, 'value' => '0812 3456'],
    ]);

    get(route('members.show', $member->person))
        ->assertOk()
        ->assertSee('reach@example.test')
        ->assertSee('0812 3456');
});
