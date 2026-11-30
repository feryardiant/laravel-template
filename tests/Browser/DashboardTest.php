<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

it('updates the dashboard in place when the date range changes', function () {
    $organization = Organization::factory()->create();

    actingAs(actingAsMember($organization, Role::Owner));

    visit('/dashboard')
        ->on()
        ->desktop()
        ->assertScript(<<<'JS'
            (() => {
                window.__snapshots = [...document.querySelectorAll('[wire\\:id]')]
                    .map((el) => el.getAttribute('wire:snapshot'))
                    .join('|');

                document.querySelector('[data-ui-trigger]').click();

                return true;
            })()
            JS)
        ->wait(0.4)
        ->assertScript(<<<'JS'
            (() => {
                const root = document.querySelector('[data-ui-popover] [role=group]');
                const buttons = [...root.querySelectorAll('button')];
                const target = buttons.find((button) => /Kemarin|Yesterday/.test(button.textContent)) ?? buttons[1] ?? buttons[0];

                target.click();

                return true;
            })()
            JS)
        ->wait(1.2)
        ->assertScript(<<<'JS'
            (() => {
                const snapshots = [...document.querySelectorAll('[wire\\:id]')]
                    .map((el) => el.getAttribute('wire:snapshot'));

                return snapshots.every((snapshot) => snapshot && JSON.parse(snapshot)) &&
                    snapshots.join('|') !== window.__snapshots;
            })()
            JS)
        ->assertNoJavaScriptErrors();
});
