<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Carbon;
use Tests\TestCase;

function localTimeUser(string $timezone): User
{
    $user = new User;
    $user->preferences = ['timezone' => $timezone];

    return $user;
}

it('converts datetimes to the user timezone', function () {
    /** @var TestCase $this */
    $this->actingAs(localTimeUser('Asia/Jakarta'));

    $this->blade('<x-local-time :date="$date" format="d M Y H:i" />', [
        'date' => Carbon::parse('2026-01-01 20:00', 'UTC'),
    ])->assertSee('02 Jan 2026 03:00');
});

it('keeps date-only values on their own day', function () {
    /** @var TestCase $this */
    $this->actingAs(localTimeUser('America/Los_Angeles'));

    $this->blade('<x-local-time :date="$date" :timezone="false" />', [
        'date' => Carbon::parse('2026-01-01', 'UTC'),
    ])->assertSee('01 Jan 2026');
});

it('falls back to the default when the date is missing', function () {
    /** @var TestCase $this */
    $this->blade('<x-local-time :date="null" default="—" />')
        ->assertSee('—');
});
