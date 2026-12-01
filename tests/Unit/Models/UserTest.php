<?php

declare(strict_types=1);

use App\Enums\Locale;
use App\Enums\Role;
use App\Models\Organization;
use App\Models\User;
use App\Support\Preferences;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('has no organization role without a membership', function () {
    $user = User::factory()->create();

    expect($user->roleIn(Organization::factory()->create()))->toBeNull();
});

it('reads the role from the persons membership', function () {
    $user = User::factory()->create();
    $person = $user->person;

    $ownerOrganization = Organization::factory()
        ->withMember($person, role: Role::Owner)
        ->create();

    $memberOrganization = Organization::factory()
        ->withMember($person, role: Role::Member)
        ->create();

    expect($user->roleIn($ownerOrganization))->toBe(Role::Owner);
    expect($user->roleIn($memberOrganization))->toBe(Role::Member);
});

it('has no role in an organization the person is not a member of', function () {
    $user = User::factory()->create();

    expect($user->roleIn(Organization::factory()->create()))->toBeNull();
});

it('ignores memberships that have finished or not started', function () {
    $user = User::factory()->create();
    $person = $user->person;

    $finished = Organization::factory()
        ->withMember($person, role: Role::Owner, finishDate: now()->subDay())
        ->create();

    $future = Organization::factory()
        ->withMember($person, role: Role::Owner, startDate: now()->addDay())
        ->create();

    expect($user->roleIn($finished))->toBeNull();
    expect($user->roleIn($future))->toBeNull();
});

it('reuses the loaded membership pivot for role checks', function () {
    $user = User::factory()->create();
    $organization = Organization::factory()
        ->withMember($user->person, role: Role::Admin)
        ->create();

    $person = $user->person->fresh();
    $organization = $person->organizations()->firstOrFail();

    expect($person->roleIn($organization))->toBe(Role::Admin)
        ->and($person->membershipIn($organization))->toBe($organization->stakeholder);

    $member = $organization->members()->whereKey($person->getKey())->firstOrFail();

    expect($member->membershipIn($organization))->toBe($member->pivot);
});

describe('preferences', function () {
    it('falls back to the system defaults without an active workspace', function () {
        $user = User::factory()->createOne();

        expect($user->preferences->toArray())->toMatchArray((new Preferences)->toArray());
    });

    it('does not copy defaults into the stored user preferences', function () {
        $user = User::factory()->createOne();

        $user->locale = Locale::English;
        $user->save();

        expect($user->fresh()->preferences->values)->toBe(['locale' => Locale::English->value]);
    });

    it('merges user preferences over the active workspace', function () {
        $organization = Organization::factory()->createOne([
            'preferences' => [
                'locale' => Locale::English->value,
                'timezone' => 'Asia/Jakarta',
            ],
        ]);

        $user = actingAsMember($organization);
        $user->preferences = ['appearance' => 'dark'];
        $user->save();

        expect($user->preferences->toArray())->toMatchArray([
            'locale' => Locale::English->value,
            'timezone' => 'Asia/Jakarta',
            'appearance' => 'dark',
        ]);
    });

    it('lets a user override a workspace default', function () {
        $organization = Organization::factory()->createOne([
            'preferences' => ['timezone' => 'Asia/Jakarta'],
        ]);

        $user = actingAsMember($organization);
        $user->timezone = 'America/New_York';
        $user->save();

        expect($user->timezone)->toBe('America/New_York');
    });

    it('falls back to the system locale when the stored locale is invalid', function () {
        $user = User::factory()->createOne(['preferences' => ['locale' => 'fr']]);

        expect($user->preferences->locale)->toBe(Locale::from((string) config('app.default_locale')));
    });

    it('removes a preference set to null instead of storing a null key', function () {
        $organization = Organization::factory()->createOne([
            'locale' => Locale::English,
            'timezone' => 'Asia/Jakarta',
        ]);

        $user = actingAsMember($organization);
        $user->locale = null;
        $user->timezone = null;
        $user->save();

        expect($user->fresh()->preferences->values)->toBe([]);
    });

    it('falls through to the workspace defaults after a preference is cleared', function () {
        $organization = Organization::factory()->createOne([
            'locale' => Locale::Indonesian,
            'timezone' => 'Asia/Jakarta',
        ]);

        $user = actingAsMember($organization);

        $user->preferences = ['locale' => null, 'timezone' => null];
        $user->save();

        $user = $user->fresh();

        expect($user->preferences->values)->toBe([]);
        expect($user->locale)->toBe(Locale::Indonesian);
        expect($user->timezone)->toBe('Asia/Jakarta');
    });
});
