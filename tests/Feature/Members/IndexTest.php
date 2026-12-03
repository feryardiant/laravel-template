<?php

declare(strict_types=1);

use App\Actions\Memberships\CreateMember;
use App\Enums\Role;
use App\Events\Memberships\MemberRoleChanged;
use App\Livewire\Members\Index;
use App\Livewire\Members\Partials\RoleModal;
use App\Models\Organization;
use App\Models\Person;
use App\Models\User;
use App\Notifications\UserRoleChangedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

uses(RefreshDatabase::class);

test('guests are redirected from the members page', function () {
    get(route('members.index'))->assertRedirect(route('login'));
});

test('a user without an organization sees an empty members page', function () {
    $user = User::factory()->withProfile()->create();

    actingAs($user);

    get(route('members.index'))
        ->assertOk()
        ->assertSee(__('You are not a member of any organization.'));
});

test('the members page lists only the current organization members', function () {
    $organization = Organization::factory()->create();

    actingAsMember($organization, Role::Owner);

    $inside = User::factory()->asMemberOf($organization)->create(['name' => 'Inside Member']);
    $outside = User::factory()->asMemberOf(Organization::factory())->create(['name' => 'Outside Member']);

    get(route('members.index'))
        ->assertOk()
        ->assertSee('Inside Member')
        ->assertDontSee('Outside Member');

    expect($inside->person)->not->toBeNull();
    expect($outside->person)->not->toBeNull();
});

test('member rows offer a view action', function () {
    $organization = Organization::factory()->create();

    actingAsMember($organization, Role::Owner);

    $member = User::factory()->asMemberOf($organization)->create();

    Livewire::test(Index::class)
        ->assertSee(__('View member'))
        ->assertSee(route('members.show', $member->person), false);
});

test('plain members can still open the view action', function () {
    $organization = Organization::factory()->create();

    actingAsMember($organization, Role::Member);

    User::factory()->asMemberOf($organization, Role::Admin)->create();

    Livewire::test(Index::class)
        ->assertSee(__('View member'))
        ->assertDontSee(__('Edit member'));
});

test('members can be filtered by role', function () {
    $organization = Organization::factory()->create();

    actingAsMember($organization, Role::Owner);

    User::factory()->asMemberOf($organization, Role::Admin)->create(['name' => 'Admin Person']);
    User::factory()->asMemberOf($organization, Role::Member)->create(['name' => 'Member Person']);

    Livewire::test(Index::class)
        ->set('role', Role::Admin->value)
        ->assertSee('Admin Person')
        ->assertDontSee('Member Person');
});

test('members can be filtered by verification status', function () {
    $organization = Organization::factory()->create();

    actingAsMember($organization, Role::Owner);

    User::factory()->asMemberOf($organization)->create(['name' => 'Verified Person']);
    User::factory()->unverified()->asMemberOf($organization)->create(['name' => 'Pending Person']);
    Person::factory()->withoutCredential()->asMemberOf($organization)->create(['name' => 'Credentialless Person']);

    Livewire::test(Index::class)
        ->set('verification', 'pending')
        ->assertSee('Pending Person')
        ->assertDontSee('Verified Person')
        ->assertDontSee('Credentialless Person');

    Livewire::test(Index::class)
        ->set('verification', 'none')
        ->assertSee('Credentialless Person')
        ->assertDontSee('Pending Person');
});

test('members can be filtered by join date', function () {
    $organization = Organization::factory()->create();

    actingAsMember($organization, Role::Owner);

    $older = User::factory()->asMemberOf($organization)->create(['name' => 'Older Member']);
    $organization->members()->updateExistingPivot($older->person->getKey(), ['start_date' => '2026-01-01']);

    $newer = User::factory()->asMemberOf($organization)->create(['name' => 'Newer Member']);
    $organization->members()->updateExistingPivot($newer->person->getKey(), ['start_date' => '2026-02-01']);

    Livewire::test(Index::class)
        ->set('joinedRange', ['start' => '2026-01-15', 'end' => null])
        ->assertSee('Newer Member')
        ->assertDontSee('Older Member');
});

test('filters and search combine with and semantics', function () {
    $organization = Organization::factory()->create();

    actingAsMember($organization, Role::Owner);

    $match = User::factory()->asMemberOf($organization, Role::Admin)->create(['name' => 'Farah Admin']);
    $organization->members()->updateExistingPivot($match->person->getKey(), ['start_date' => '2026-02-01']);

    $other = User::factory()->asMemberOf($organization, Role::Admin)->create(['name' => 'Other Admin']);
    $organization->members()->updateExistingPivot($other->person->getKey(), ['start_date' => '2026-02-01']);

    $unverified = User::factory()->unverified()->asMemberOf($organization, Role::Admin)->create(['name' => 'Farah Pending']);
    $organization->members()->updateExistingPivot($unverified->person->getKey(), ['start_date' => '2026-02-01']);

    $member = User::factory()->asMemberOf($organization, Role::Member)->create(['name' => 'Farah Member']);
    $organization->members()->updateExistingPivot($member->person->getKey(), ['start_date' => '2026-02-01']);

    $old = User::factory()->asMemberOf($organization, Role::Admin)->create(['name' => 'Farah Old']);
    $organization->members()->updateExistingPivot($old->person->getKey(), ['start_date' => '2025-01-01']);

    Livewire::test(Index::class)
        ->set('role', Role::Admin->value)
        ->set('verification', 'verified')
        ->set('joinedRange', ['start' => '2026-01-01', 'end' => '2026-12-31'])
        ->set('search', 'Farah')
        ->assertSee('Farah Admin')
        ->assertDontSee('Other Admin')
        ->assertDontSee('Farah Pending')
        ->assertDontSee('Farah Member')
        ->assertDontSee('Farah Old');
});

test('changing a filter from a later page resets pagination and the selection', function () {
    $organization = Organization::factory()->create();

    actingAsMember($organization, Role::Owner);

    User::factory()->count(11)->asMemberOf($organization, Role::Member)->create();

    $memberId = $organization->members()->value('people.id');

    Livewire::test(Index::class)
        ->call('gotoPage', 2)
        ->set('selected', [$memberId])
        ->assertSet('selected', [$memberId])
        ->set('role', Role::Admin->value)
        ->assertSet('selected', [])
        ->assertSet('paginators.page', 1);
});

test('clearing filters restores the excluded members', function () {
    $organization = Organization::factory()->create();

    actingAsMember($organization, Role::Owner);

    User::factory()->asMemberOf($organization, Role::Admin)->create(['name' => 'Admin Person']);
    User::factory()->asMemberOf($organization, Role::Member)->create(['name' => 'Member Person']);

    Livewire::test(Index::class)
        ->set('role', Role::Admin->value)
        ->assertSee('Admin Person')
        ->assertDontSee('Member Person')
        ->set('role', null)
        ->assertSee('Admin Person')
        ->assertSee('Member Person');
});

test('the join date filter includes both boundary days', function () {
    $organization = Organization::factory()->create();

    actingAsMember($organization, Role::Owner);

    $onDay = User::factory()->asMemberOf($organization)->create(['name' => 'On Day']);
    $organization->members()->updateExistingPivot($onDay->person->getKey(), ['start_date' => '2026-02-01']);

    $nextDay = User::factory()->asMemberOf($organization)->create(['name' => 'Next Day']);
    $organization->members()->updateExistingPivot($nextDay->person->getKey(), ['start_date' => '2026-02-02']);

    Livewire::test(Index::class)
        ->set('joinedRange', ['start' => '2026-02-01', 'end' => '2026-02-01'])
        ->assertSee('On Day')
        ->assertDontSee('Next Day');
});

test('the join date filter falls back to the person created date', function () {
    $organization = Organization::factory()->create();

    actingAsMember($organization, Role::Owner);

    $member = User::factory()->asMemberOf($organization)->create(['name' => 'No Start Date']);
    $organization->members()->updateExistingPivot($member->person->getKey(), ['start_date' => null]);
    $member->person->forceFill(['created_at' => '2026-02-01 10:00:00'])->saveQuietly();

    Livewire::test(Index::class)
        ->set('joinedRange', ['start' => '2026-02-01', 'end' => '2026-02-01'])
        ->assertSee('No Start Date');
});

test('the join date filter follows the user timezone', function () {
    $organization = Organization::factory()->create();

    $owner = actingAsMember($organization, Role::Owner);
    $owner->timezone = 'Asia/Jakarta';
    $owner->save();

    $member = User::factory()->asMemberOf($organization)->create(['name' => 'Near Midnight']);
    $organization->members()->updateExistingPivot($member->person->getKey(), ['start_date' => null]);
    $member->person->forceFill(['created_at' => '2026-02-01 18:30:00'])->saveQuietly();

    Livewire::test(Index::class)
        ->set('joinedRange', ['start' => '2026-02-02', 'end' => '2026-02-02'])
        ->assertSee('Near Midnight')
        ->set('joinedRange', ['start' => '2026-02-01', 'end' => '2026-02-01'])
        ->assertDontSee('Near Midnight');
});

test('the members table shows role labels and verification status', function () {
    $organization = Organization::factory()->create();

    actingAsMember($organization, Role::Owner);

    User::factory()->asMemberOf($organization, Role::Admin)->create();
    User::factory()->unverified()->asMemberOf($organization, Role::Member)->create();

    Livewire::test(Index::class)
        ->assertSee(__('Admin'))
        ->assertSee(__('Verified'))
        ->assertSee(__('Waiting'));
});

test('member photos render in the member list', function () {
    $organization = Organization::factory()->create();

    actingAsMember($organization, Role::Owner);

    $member = User::factory()->asMemberOf($organization)->create();
    $member->person->update(['photo_url' => 'photos/member.jpg']);

    get(route('members.index'))
        ->assertOk()
        ->assertSee(route('uploads', ['path' => 'photos/member.jpg']));
});

test('members are paginated', function () {
    $organization = Organization::factory()->create();

    actingAsMember($organization, Role::Owner);

    User::factory()->count(14)->asMemberOf($organization)->create();

    Livewire::test(Index::class)
        ->assertViewHas('members', fn ($members) => $members->count() === 10 && $members->total() === 15)
        ->call('gotoPage', 2)
        ->assertViewHas('members', fn ($members) => $members->count() === 5);
});

test('members can be searched by name and email', function () {
    $organization = Organization::factory()->create();

    actingAsMember($organization, Role::Owner);

    User::factory()->asMemberOf($organization)->create([
        'name' => 'Alice Wonder',
        'email' => 'alice@example.com',
    ]);
    User::factory()->asMemberOf($organization)->create([
        'name' => 'Bob Builder',
        'email' => 'bob@example.com',
    ]);

    Livewire::test(Index::class)
        ->set('search', 'alice')
        ->assertSee('Alice Wonder')
        ->assertDontSee('Bob Builder')
        ->set('search', 'bob@example')
        ->assertSee('Bob Builder')
        ->assertDontSee('Alice Wonder');
});

test('a role change promotes within the current organization only', function () {
    Notification::fake();

    $organization = Organization::factory()->create();
    $otherOrganization = Organization::factory()->create();

    actingAsMember($organization, Role::Admin);

    $member = User::factory()->asMemberOf($organization, Role::Member)->create();
    app(CreateMember::class)->attach($otherOrganization, $member->person, startDate: now(), role: Role::Member);

    Livewire::test(RoleModal::class)
        ->call('confirm', $member->person->getKey(), Role::Admin->value)
        ->call('change')
        ->assertHasNoErrors();

    expect($member->person->roleIn($organization))->toBe(Role::Admin);
    expect($member->person->roleIn($otherOrganization))->toBe(Role::Member);

    Notification::assertSentTo($member, UserRoleChangedNotification::class);
});

test('role change notifications are queued', function () {
    Queue::fake();

    $organization = Organization::factory()->create();

    actingAsMember($organization, Role::Admin);

    $member = User::factory()->asMemberOf($organization, Role::Member)->create();

    Livewire::test(RoleModal::class)
        ->call('confirm', $member->person->getKey(), Role::Admin->value)
        ->call('change');

    Queue::assertPushed(SendQueuedNotifications::class);
});

test('a role change dispatches the member role changed event', function () {
    Event::fake([MemberRoleChanged::class]);

    $organization = Organization::factory()->create();

    actingAsMember($organization, Role::Admin);

    $member = User::factory()->asMemberOf($organization, Role::Member)->create();

    Livewire::test(RoleModal::class)
        ->call('confirm', $member->person->getKey(), Role::Admin->value)
        ->call('change');

    Event::assertDispatched(
        MemberRoleChanged::class,
        fn (MemberRoleChanged $event) => $event->organization->is($organization)
            && $event->person->is($member->person)
            && $event->fromRole === Role::Member
            && $event->toRole === Role::Admin,
    );
});

test('an admin cannot demote an owner', function () {
    $organization = Organization::factory()->create();

    actingAsMember($organization, Role::Admin);

    $owner = User::factory()->asMemberOf($organization, Role::Owner)->create();

    Livewire::test(RoleModal::class)
        ->call('confirm', $owner->person->getKey(), Role::Member->value)
        ->call('change')
        ->assertForbidden();

    expect($owner->person->roleIn($organization))->toBe(Role::Owner);
});

test('a plain member cannot change roles', function () {
    $organization = Organization::factory()->create();

    actingAsMember($organization, Role::Member);

    $member = User::factory()->asMemberOf($organization, Role::Member)->create();

    Livewire::test(RoleModal::class)
        ->call('confirm', $member->person->getKey(), Role::Admin->value)
        ->call('change')
        ->assertForbidden();

    expect($member->person->roleIn($organization))->toBe(Role::Member);
});
