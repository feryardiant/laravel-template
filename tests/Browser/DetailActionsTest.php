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
        ->assertSee(__('Remove member'))
        ->click(__('Remove member'))
        ->wait(0.3)
        ->assertSee(__('Remove :name from this organization? The person and any login credential are preserved.', [
            'name' => $member->name,
        ]));
});

it('opens the contact overflow menu from the detail page', function () {
    $owner = browserMember(Role::Owner);
    $contact = contactOrganization(Organization::query()->firstOrFail(), ['name' => 'Detail Contact']);

    actingAs($owner);

    visit('/contacts/'.$contact->uuid)
        ->click('button[aria-label="'.__('Actions for :name', ['name' => 'Detail Contact']).'"]')
        ->wait(0.3)
        ->assertSee(__('Delete contact'))
        ->click(__('Delete contact'))
        ->wait(0.3)
        ->assertSee(__('Delete :name from your contacts?', ['name' => 'Detail Contact']));
});
