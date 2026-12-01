<?php

declare(strict_types=1);

use App\Actions\Memberships\CreateMember;
use App\Enums\Locale;
use App\Livewire\Settings\Preferences;
use App\Models\Organization;
use App\Models\User;
use App\Support\CurrentOrganization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

uses(RefreshDatabase::class);

test('preferences page is displayed', function () {
    actingAs($user = User::factory()->create(['locale' => Locale::English, 'timezone' => 'Asia/Jakarta']));

    get(route('preferences.edit'))
        ->assertOk()
        ->assertSee('Preferences')
        ->assertSee(__('Bahasa Indonesia'))
        ->assertSee('Asia/Jakarta');

    Livewire::test(Preferences::class)
        ->assertSet('locale', Locale::English->value)
        ->assertSet('timezone', 'Asia/Jakarta');
});

test('guests are redirected from the preferences page', function () {
    get(route('preferences.edit'))->assertRedirect(route('login'));
});

test('unverified users are redirected from the preferences page', function () {
    actingAs(User::factory()->unverified()->create());

    get(route('preferences.edit'))->assertRedirect(route('verification.notice'));
});

test('locale can be updated without changing the timezone', function () {
    actingAs($user = User::factory()->create([
        'preferences' => [
            'locale' => Locale::Indonesian->value,
            'timezone' => 'Asia/Jakarta',
            'appearance' => 'dark',
        ],
    ]));

    Livewire::test(Preferences::class)
        ->set('locale', Locale::English->value)
        ->call('save')
        ->assertHasNoErrors();

    expect($user->refresh())
        ->locale->toBe(Locale::English)
        ->timezone->toBe('Asia/Jakarta')
        ->and($user->preferences->appearance)->toBe('dark');
});

test('timezone can be updated without changing the locale', function () {
    actingAs($user = User::factory()->create([
        'locale' => Locale::English,
        'timezone' => null,
    ]));

    Livewire::test(Preferences::class)
        ->set('timezone', 'America/New_York')
        ->call('save')
        ->assertHasNoErrors();

    expect($user->refresh())
        ->locale->toBe(Locale::English)
        ->timezone->toBe('America/New_York');
});

test('appearance can be updated without changing other preferences', function () {
    actingAs($user = User::factory()->createOne([
        'preferences' => [
            'locale' => Locale::English->value,
            'timezone' => 'Asia/Jakarta',
            'appearance' => 'light',
            'sidebar' => 'collapsed',
        ],
    ]));

    Livewire::test(Preferences::class)
        ->set('appearance', 'dark')
        ->call('save')
        ->assertHasNoErrors();

    expect($user->refresh())
        ->locale->toBe(Locale::English)
        ->timezone->toBe('Asia/Jakarta')
        ->and($user->preferences->appearance)->toBe('dark')
        ->and($user->preferences->values['sidebar'])->toBe('collapsed');
});

test('updating a user preference does not copy the workspace defaults', function () {
    $organization = Organization::factory()->createOne([
        'locale' => Locale::English,
        'timezone' => 'Asia/Jakarta',
    ]);

    $user = actingAsMember($organization);

    Livewire::test(Preferences::class)
        ->set('appearance', 'dark')
        ->call('save')
        ->assertHasNoErrors();

    $user = $user->refresh();

    expect($user->preferences->values)->toBe(['appearance' => 'dark']);
    expect($user->preferences->toArray())->toBe([
        'appearance' => 'dark',
        'locale' => Locale::English->value,
        'timezone' => 'Asia/Jakarta',
    ]);
});

test('updating a user preference across workspaces', function () {
    $first = Organization::factory()->createOne([
        'locale' => Locale::English,
        'timezone' => 'UTC',
    ]);

    $second = Organization::factory()->createOne([
        'locale' => Locale::Indonesian,
        'timezone' => 'UTC',
    ]);

    $user = actingAsMember($first);

    Livewire::test(Preferences::class)
        ->set('locale', Locale::Indonesian)
        ->call('save')
        ->assertHasNoErrors();

    $user = $user->refresh();

    expect($user->preferences->values)->toBe(['locale' => Locale::Indonesian->value]);

    app(CreateMember::class)->attach($second, $user->person, startDate: now());
    session([CurrentOrganization::SESSION_KEY => $second->getKey()]);

    Livewire::test(Preferences::class)
        ->set('timezone', 'Asia/Jakarta')
        ->call('save')
        ->assertHasNoErrors();

    $user = $user->refresh();

    expect($user->preferences->values)->toBe([
        'locale' => Locale::Indonesian->value,
        'timezone' => 'Asia/Jakarta',
    ]);

    expect($user->preferences->toArray())->toBe([
        'appearance' => 'system',
        'locale' => Locale::Indonesian->value,
        'timezone' => 'Asia/Jakarta',
    ]);
});

test('the save button is disabled until a preference changes', function () {
    actingAs(User::factory()->create());

    Livewire::test(Preferences::class)
        ->assertViewHas('hasChanges', false)
        ->set('locale', Locale::English->value)
        ->assertViewHas('hasChanges', true)
        ->call('save')
        ->assertViewHas('hasChanges', false);
});

test('the saved appearance is applied on page load', function () {
    actingAs(User::factory()->create(['preferences' => ['appearance' => 'dark']]));

    get(route('dashboard'))
        ->assertOk()
        ->assertSee("window.Flux.applyAppearance('dark')", false);
});

test('invalid preferences are rejected', function () {
    actingAs($user = User::factory()->createOne([
        'locale' => Locale::Indonesian,
        'timezone' => 'Asia/Jakarta',
    ]));

    Livewire::test(Preferences::class)
        ->set('locale', 'fr')
        ->set('timezone', 'Mars/Phobos')
        ->set('appearance', 'sepia')
        ->call('save')
        ->assertHasErrors(['locale', 'timezone', 'appearance']);

    expect($user->refresh())
        ->locale->toBe(Locale::Indonesian)
        ->timezone->toBe('Asia/Jakarta');
});

test('guests cannot save preferences', function () {
    Livewire::test(Preferences::class)->assertForbidden();
});
