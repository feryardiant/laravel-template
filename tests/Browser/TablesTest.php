<?php

declare(strict_types=1);

use App\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

it('keeps the table toolbar inside the 640px viewport', function (string $path) {
    actingAs(browserMember(Role::Owner));

    visit($path)
        ->resize(640, 900)
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth');
})->with(['/members', '/contacts']);

it('gives the table search a readable desktop width', function (string $path) {
    actingAs(browserMember(Role::Owner));

    visit($path)
        ->resize(1200, 900)
        ->assertScript('document.querySelector("input[type=search]")?.getBoundingClientRect().width >= 200');
})->with(['/members', '/contacts']);
