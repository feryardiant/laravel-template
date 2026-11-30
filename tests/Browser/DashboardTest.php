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
                window.__dashboardRoots = () => [...document.querySelectorAll('[wire\\:id]')].filter((el) => {
                    try {
                        return JSON.parse(el.getAttribute('wire:snapshot')).memo.name === 'dashboard';
                    } catch {
                        return false;
                    }
                });

                const root = window.__dashboardRoots()[0] ?? null;

                window.__dashboard = {
                    id: root?.getAttribute('wire:id') ?? null,
                    snapshot: root?.getAttribute('wire:snapshot') ?? null,
                };

                document.querySelector('[data-ui-trigger]').click();

                return window.__dashboard.id !== null;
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
                const roots = window.__dashboardRoots();

                if (roots.length !== 1) {
                    return `expected one dashboard root, found ${roots.length}`;
                }

                return roots[0].getAttribute('wire:id') === window.__dashboard.id &&
                    roots[0].getAttribute('wire:snapshot') !== window.__dashboard.snapshot;
            })()
            JS)
        ->assertNoJavaScriptErrors();
});
