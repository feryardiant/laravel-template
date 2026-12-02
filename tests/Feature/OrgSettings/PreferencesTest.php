<?php

declare(strict_types=1);

use App\Actions\Memberships\CreateMember;
use App\Enums\Locale;
use App\Enums\Role;
use App\Livewire\OrgSettings\Preferences;
use App\Models\Organization;
use App\Models\User;
use App\Support\CurrentOrganization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

uses(RefreshDatabase::class);

it('renders the system defaults for a workspace without preferences', function () {
    $organization = Organization::factory()->createOne();

    actingAsMember($organization, Role::Owner);

    Livewire::test(Preferences::class)
        ->assertSet('locale', (string) config('app.default_locale'))
        ->assertSet('timezone', (string) config('app.timezone'))
        ->assertSet('appearance', 'system');
});

it('updates the workspace preferences', function () {
    $organization = Organization::factory()->createOne();

    actingAsMember($organization, Role::Owner);

    Livewire::test(Preferences::class)
        ->set('locale', Locale::English->value)
        ->set('timezone', 'Asia/Jakarta')
        ->set('appearance', 'dark')
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched(
            'toast-show',
            fn (string $name, array $params): bool => ($params['duration'] ?? null) === 0
                && ($params['link']['href'] ?? null) === route('org-settings.preferences')
                && ($params['link']['label'] ?? null) === __('Reload page'),
        );

    expect($organization->fresh()->preferences->values)->toBe([
        'locale' => Locale::English->value,
        'timezone' => 'Asia/Jakarta',
        'appearance' => 'dark',
    ]);
});

it('disables the save button until a preference changes', function () {
    $organization = Organization::factory()->createOne();

    actingAsMember($organization, Role::Owner);

    Livewire::test(Preferences::class)
        ->assertViewHas('hasChanges', false)
        ->set('locale', Locale::English->value)
        ->assertViewHas('hasChanges', true)
        ->call('save')
        ->assertViewHas('hasChanges', false);
});

it('validates the workspace preferences', function () {
    $organization = Organization::factory()->createOne();

    actingAsMember($organization, Role::Owner);

    Livewire::test(Preferences::class)
        ->set('locale', 'fr')
        ->set('timezone', 'Mars/Phobos')
        ->set('appearance', 'sepia')
        ->call('save')
        ->assertHasErrors(['locale', 'timezone', 'appearance']);
});

it('forbids members from opening the workspace preferences', function () {
    $organization = Organization::factory()->createOne();

    actingAsMember($organization, Role::Member);

    Livewire::test(Preferences::class)->assertForbidden();
});

it('is not available without an active organization', function () {
    actingAs(User::factory()->withProfile()->createOne());

    get(route('org-settings.preferences'))->assertNotFound();
});

it('shows the preferences tab for managers', function () {
    $organization = Organization::factory()->createOne();

    actingAsMember($organization, Role::Owner);

    get(route('org-settings.general'))->assertSee(__('Preferences'));
});

it('rejects a stale page after the active workspace changes', function () {
    $root = Organization::factory()->asRootTenant()->createOne();
    $first = Organization::factory()->asTenantOf($root)->createOne();
    $second = Organization::factory()->asTenantOf($root)->createOne();

    $user = User::factory()->withProfile()->createOne();
    app(CreateMember::class)->attach($first, $user->person, isPrimary: true, role: Role::Owner);
    app(CreateMember::class)->attach($second, $user->person, role: Role::Owner);

    actingAs($user);
    session([CurrentOrganization::SESSION_KEY => $first->getKey()]);

    $page = Livewire::test(Preferences::class);

    session([CurrentOrganization::SESSION_KEY => $second->getKey()]);

    $page->set('locale', Locale::English->value)->call('save')->assertStatus(409);

    expect($second->fresh()->preferences->values)->toBe([]);
});
