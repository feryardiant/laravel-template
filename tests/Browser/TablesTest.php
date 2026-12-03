<?php

declare(strict_types=1);

use App\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

it('keeps the table toolbar inside the 640px viewport', function (string $path) {
    actingAs(browserMember(Role::Owner));

    $page = visit($path)->resize(640, 900);

    $page->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('button[aria-label="'.__('Filters').'"]')
        ->wait(0.3)
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth');
})->with(['/members', '/contacts']);

it('gives the table search a readable desktop width', function (string $path) {
    actingAs(browserMember(Role::Owner));

    visit($path)
        ->resize(1200, 900)
        ->assertScript('document.querySelector("input[type=search]")?.getBoundingClientRect().width >= 200');
})->with(['/members', '/contacts']);

it('keeps the toolbar on one line at tablet and desktop widths', function (string $path, int $width) {
    actingAs(browserMember(Role::Owner));

    visit($path)
        ->resize($width, 900)
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertScript(<<<'JS'
            (() => {
                const filter = document.querySelector('[data-ui-select] [role=combobox]');
                const search = document.querySelector('input[type=search]');

                return filter !== null
                    && search !== null
                    && Math.abs(filter.getBoundingClientRect().top - search.getBoundingClientRect().top) < 8;
            })()
        JS);
})->with([
    ['/members', 768],
    ['/members', 1200],
    ['/contacts', 768],
    ['/contacts', 1200],
]);

it('keeps the page actions beside the heading when there is room', function (string $path) {
    actingAs(browserMember(Role::Owner));

    visit($path)
        ->resize(1200, 900)
        ->assertScript('getComputedStyle(document.querySelector(\'header[class*="2xl/page:flex-row"]\')).flexDirection === "row"');
})->with(['/members', '/contacts']);
