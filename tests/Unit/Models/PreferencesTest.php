<?php

declare(strict_types=1);

use App\Enums\Locale;
use App\Models\Organization;
use App\Models\User;
use App\Support\Preferences;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('falls back to the system defaults for a workspace', function () {
    $organization = Organization::factory()->create();

    expect($organization->preferences->toArray())->toMatchArray((new Preferences)->toArray());
});

it('merges workspace preferences over the system defaults', function () {
    $organization = Organization::factory()->create([
        'preferences' => [
            'locale' => Locale::English->value,
            'appearance' => 'dark',
        ],
    ]);

    expect($organization->preferences->toArray())->toMatchArray([
        'locale' => Locale::English->value,
        'timezone' => (new Preferences)->timezone,
        'appearance' => 'dark',
    ]);
});

it('merges user preferences over the active workspace', function () {
    $organization = Organization::factory()->create([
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
    $organization = Organization::factory()->create([
        'preferences' => ['timezone' => 'Asia/Jakarta'],
    ]);

    $user = actingAsMember($organization);
    $user->timezone = 'America/New_York';
    $user->save();

    expect($user->timezone)->toBe('America/New_York');
});

it('falls back to the system defaults without an active workspace', function () {
    $user = User::factory()->create();

    expect($user->preferences->toArray())->toMatchArray((new Preferences)->toArray());
});

it('keeps the stored preferences separate from the merged defaults', function () {
    $organization = Organization::factory()->create([
        'preferences' => ['appearance' => 'dark'],
    ]);

    expect($organization->rawPreferences())->toBe(['appearance' => 'dark']);
});

it('does not copy defaults into the stored user preferences', function () {
    $user = User::factory()->create();

    $user->locale = Locale::English;
    $user->save();

    expect($user->fresh()->rawPreferences())->toBe(['locale' => Locale::English->value]);
});
