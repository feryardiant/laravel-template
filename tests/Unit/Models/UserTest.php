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
    dataset('factoryState', [
        'preferences key' => fn () => [
            'preferences' => [
                'locale' => Locale::English->value,
                'timezone' => 'UTC',
            ],
        ],
        'mutator keys' => fn () => [
            'locale' => Locale::English,
            'timezone' => 'UTC',
        ],
    ]);

    it('falls back to the system defaults without an active workspace', function () {
        $user = User::factory()->createOne();

        expect($user->preferences->values)->toBe([], 'keeps the stored preferences separate from the merged values');
        expect($user->preferences->toArray())->toBe((new Preferences)->toArray());
    });

    it('merges preferences via preferences field', function (array $factoryState) {
        $user = User::factory()->createOne($factoryState);

        $user->preferences = [
            'locale' => Locale::Indonesian->value,
            'timezone' => 'Asia/Jakarta',
        ];

        $user->save();

        $user = $user->refresh();

        expect($user->preferences->values)->toBe([
            'locale' => Locale::Indonesian->value,
            'timezone' => 'Asia/Jakarta',
        ], 'keeps the stored preferences separate from the merged values');

        expect($user->preferences->toArray())->toBe([
            'appearance' => 'system',
            'locale' => Locale::Indonesian->value,
            'timezone' => 'Asia/Jakarta',
        ]);
    })->with('factoryState');

    it('merges preferences via mutator fields', function (array $factoryState) {
        $user = User::factory()->createOne($factoryState);

        $user->locale = Locale::Indonesian;
        $user->timezone = 'Asia/Jakarta';

        $user->save();

        $user = $user->refresh();

        expect($user->preferences->values)->toMatchArray([
            'locale' => Locale::Indonesian->value,
            'timezone' => 'Asia/Jakarta',
        ], 'keeps the stored preferences separate from the merged values');

        expect($user->preferences->toArray())->toMatchArray([
            'appearance' => 'system',
            'locale' => Locale::Indonesian->value,
            'timezone' => 'Asia/Jakarta',
        ]);
    })->with('factoryState');

    it('removes preferences when preferences field set to null', function (array $factoryState) {
        $user = User::factory()->createOne($factoryState);

        $user->preferences = null;

        $user->save();

        expect($user->preferences->values)->toBe([], 'keeps the stored preferences separate from the merged values');
        expect($user->preferences->toArray())->toMatchArray((new Preferences)->toArray());
    })->with('factoryState');

    it('removes preferences when preferences field contains null values', function (array $factoryState) {
        $user = User::factory()->createOne($factoryState);

        $user->preferences = ['locale' => null, 'timezone' => null];

        $user->save();

        expect($user->preferences->values)->toBe([], 'keeps the stored preferences separate from the merged values');
        expect($user->preferences->toArray())->toMatchArray((new Preferences)->toArray());
    })->with('factoryState');

    it('removes preferences when mutator fields set to null', function (array $factoryState) {
        $user = User::factory()->createOne($factoryState);

        $user->locale = null;
        $user->timezone = null;

        $user->save();

        $user = $user->refresh();

        expect($user->preferences->values)->toBe([], 'keeps the stored preferences separate from the merged values');
        expect($user->preferences->toArray())->toMatchArray((new Preferences)->toArray());
    })->with('factoryState');

    it('lets a user override a workspace default', function () {
        $organization = Organization::factory()->createOne([
            'preferences' => ['timezone' => 'Asia/Jakarta'],
        ]);

        $user = actingAsMember($organization);

        $user->timezone = 'America/New_York';

        $user->save();

        $user = $user->refresh();

        expect($user->timezone)->toBe('America/New_York');
    });

    it('falls through to the workspace defaults after a preference is cleared', function () {
        $organization = Organization::factory()->createOne([
            'preferences' => [
                'locale' => Locale::English->value,
                'timezone' => 'Asia/Jakarta',
            ],
        ]);

        $user = actingAsMember($organization);

        $user->preferences = ['locale' => null, 'timezone' => null];

        $user->save();

        $user = $user->refresh();

        expect($user->preferences->values)->toBe([]);
        expect($user->locale)->toBe(Locale::English);
        expect($user->timezone)->toBe('Asia/Jakarta');
    });

    it('removes a preference set to null instead of storing a null key', function () {
        $organization = Organization::factory()->createOne([
            'preferences' => [
                'locale' => Locale::English->value,
                'timezone' => 'Asia/Jakarta',
            ],
        ]);

        $user = actingAsMember($organization);

        $user->locale = null;
        $user->timezone = null;

        $user->save();

        $user = $user->refresh();

        expect($user->preferences->values)->toBe([]);
    });
});
