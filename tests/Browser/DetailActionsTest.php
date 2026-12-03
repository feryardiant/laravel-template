<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

it('opens the member overflow menu from the detail page', function () {
    $owner = browserMember(Role::Owner);
    $member = browserMember(Role::Member);

    actingAs($owner);

    visit('/members/'.$member->person->uuid)
        ->click('button[aria-label="'.__('Actions for :name', ['name' => $member->name]).'"]')
        ->wait(0.3)
        ->assertSee(__('Promote admin'))
        ->assertSee(__('Remove member'));
});

it('edits a member from the detail page', function () {
    $owner = browserMember(Role::Owner);
    $member = browserMember(Role::Member);

    actingAs($owner);

    visit('/members/'.$member->person->uuid)
        ->click(__('Edit member'))
        ->wait(0.5)
        ->fill('dialog[open] input[name="name"]', 'Detail Rename')
        ->click('dialog[open] button[type="submit"]')
        ->wait(0.8)
        ->assertSee(__('Member updated.'))
        ->assertSee('Detail Rename');
});

it('promotes a member from the detail page', function () {
    $owner = browserMember(Role::Owner);
    $member = browserMember(Role::Member);

    actingAs($owner);

    $page = visit('/members/'.$member->person->uuid);

    $page->click('button[aria-label="'.__('Actions for :name', ['name' => $member->name]).'"]')
        ->wait(0.3)
        ->click(__('Promote admin'))
        ->wait(0.4)
        ->click('dialog[open] footer button[wire\:click]')
        ->wait(0.8)
        ->assertSee(__('Member promoted to Admin.'))
        ->click('button[aria-label="'.__('Actions for :name', ['name' => $member->name]).'"]')
        ->wait(0.3)
        ->assertSee(__('Demote admin'));
});

it('removes a member from the detail page', function () {
    $owner = browserMember(Role::Owner);
    $member = browserMember(Role::Member);

    actingAs($owner);

    $page = visit('/members/'.$member->person->uuid);

    $page->click('button[aria-label="'.__('Actions for :name', ['name' => $member->name]).'"]')
        ->wait(0.3)
        ->click(__('Remove member'))
        ->wait(0.4)
        ->click('dialog[open] footer button[wire\:click]')
        ->wait(0.8)
        ->assertPathIs('/members')
        ->assertDontSee($member->name);
});

it('opens the contact overflow menu from the detail page', function () {
    $owner = browserMember(Role::Owner);
    $contact = contactOrganization(Organization::query()->firstOrFail(), ['name' => 'Detail Contact']);

    actingAs($owner);

    visit('/contacts/'.$contact->uuid)
        ->click('button[aria-label="'.__('Actions for :name', ['name' => 'Detail Contact']).'"]')
        ->wait(0.3)
        ->assertSee(__('Delete contact'));
});

it('edits a contact from the detail page', function () {
    $owner = browserMember(Role::Owner);
    $contact = contactOrganization(Organization::query()->firstOrFail(), ['name' => 'Original Contact']);

    actingAs($owner);

    visit('/contacts/'.$contact->uuid)
        ->click(__('Edit contact'))
        ->wait(0.5)
        ->fill('dialog[open] input[name="name"]', 'Renamed Contact')
        ->click('dialog[open] button[type="submit"]')
        ->wait(0.8)
        ->assertSee(__('Contact updated.'))
        ->assertSee('Renamed Contact');
});

it('deletes a contact from the detail page', function () {
    $owner = browserMember(Role::Owner);
    $contact = contactOrganization(Organization::query()->firstOrFail(), ['name' => 'Delete From Detail']);

    actingAs($owner);

    $page = visit('/contacts/'.$contact->uuid);

    $page->click('button[aria-label="'.__('Actions for :name', ['name' => 'Delete From Detail']).'"]')
        ->wait(0.3)
        ->click(__('Delete contact'))
        ->wait(0.4)
        ->click('dialog[open] footer button[wire\:click]')
        ->wait(0.8)
        ->assertPathIs('/contacts');
});
