<?php

declare(strict_types=1);

use App\Actions\Tenancies\ToggleFeature;
use App\Enums\Feature;
use App\Enums\Locale;
use App\Enums\Role;
use App\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

describe('accessibilities', function () {
    it('has no serious accessibility issues on the preferences page', function (string $device) {
        $owner = browserMember(Role::Owner);

        actingAs($owner);

        visit('/settings/preferences')->on()->{$device}()
            ->assertNoAccessibilityIssues()
            ->assertNoJavaScriptErrors();
    })->with(['desktop', 'mobile']);
});

describe('usabilities', function () {
    it('lets the settings navigation scroll inside the viewport', function () {
        $member = browserMember(Role::Member);

        actingAs($member);

        visit('/settings/profile')->on()->desktop()
            ->assertScript(<<<'JS'
                (() => {
                    const nav = [...document.querySelectorAll('aside')].find((element) => element.className.includes('md:sticky'));

                    if (!nav) {
                        return false;
                    }

                    const style = getComputedStyle(nav);

                    return style.overflowY === 'auto'
                        && Math.abs(parseFloat(style.maxHeight) - (window.innerHeight - 48)) <= 1;
                })()
            JS);
    });

    it('applies the saved appearance after navigation', function () {
        $member = browserMember(Role::Member);

        actingAs($member);

        $page = visit('/settings/preferences');

        $page->click('Gelap')
            ->click('Simpan')
            ->assertSee('Preferensi Anda telah diperbarui.');

        $page->navigate('/dashboard')
            ->wait(0.5)
            ->assertScript('document.documentElement.classList.contains("dark")');

        $page->navigate('/settings/preferences')
            ->wait(0.5)
            ->click('Terang')
            ->click('Simpan')
            ->assertSee('Preferensi Anda telah diperbarui.');

        $page->navigate('/dashboard')
            ->wait(0.5)
            ->assertScript('! document.documentElement.classList.contains("dark")');
    });
});

it('lets a user update their own profile', function () {
    $member = browserMember(Role::Member);

    app(ToggleFeature::class)->activate(Organization::query()->firstOrFail(), Feature::ProfileSelfEdit);

    actingAs($member);

    $page = visit('/settings/profile');

    $page->fill('name', 'Nama Baru')
        ->click('Simpan')
        ->assertSee(__('Profile updated.'));

    $page->navigate('/settings/profile')
        ->assertValue('name', 'Nama Baru');
});

it('updates locale and offers to reload the page', function () {
    $member = browserMember(Role::Member);

    actingAs($member);

    $page = visit('/settings/preferences');

    $page->click('Bahasa Inggris')
        ->click('Simpan')
        ->assertSee('Preferensi Anda telah diperbarui.')
        ->assertScript('document.querySelector("[data-flux-toast-dialog] ui-close button")?.getAttribute("aria-label") === "Tutup"')
        ->click('Muat ulang halaman')
        ->wait(0.8)
        ->assertSee('Preferences');

    expect($member->refresh()->locale->value)->toBe('en');
});

it('saves the latest preference selection', function () {
    $member = browserMember(Role::Member);

    actingAs($member);

    $page = visit('/settings/preferences');

    $page->click('Bahasa Inggris')
        ->click('Bahasa Indonesia')
        ->click('Bahasa Inggris')
        ->click('Simpan')
        ->wait(1);

    expect($member->refresh()->locale)->toBe(Locale::English);
});

it('applies the preferred locale to livewire updates', function () {
    $member = browserMember(Role::Member, ['locale' => Locale::English]);

    app(ToggleFeature::class)->activate(Organization::query()->firstOrFail(), Feature::ProfileSelfEdit);

    actingAs($member);

    $page = visit('/settings/profile');

    $page->fill('name', 'English Name')
        ->click('Save')
        ->assertSee(__('Profile updated.', [], 'en'));
});

it('shows a validation error when the timezone is empty', function () {
    $member = browserMember(Role::Member, ['locale' => Locale::English]);

    actingAs($member);

    $page = visit('/settings/preferences');

    $page->script(<<<'JS'
        const select = document.querySelector('select[data-flux-select-native]');
        select.value = '';
        select.dispatchEvent(new Event('change', { bubbles: true }));
    JS);

    $page->click('Save')
        ->assertSee('The timezone field is required.');

    expect($member->refresh()->timezone)->toBe('UTC');
});

it('updates timezone and offers to reload the page', function () {
    $member = browserMember(Role::Member, ['timezone' => null]);

    actingAs($member);

    $page = visit('/settings/preferences');

    $page->select('select[data-flux-select-native]', 'Asia/Jakarta')
        ->click('Simpan')
        ->assertSee('Preferensi Anda telah diperbarui.')
        ->click('Muat ulang halaman')
        ->wait(0.8)
        ->assertScript('document.querySelector("select[data-flux-select-native]").value === "Asia/Jakarta"');

    expect($member->refresh()->timezone)->toBe('Asia/Jakarta');
});

it('persists the appearance preference', function () {
    $member = browserMember(Role::Member);

    actingAs($member);

    $page = visit('/settings/preferences');

    $page->click('Gelap')
        ->click('Simpan')
        ->assertSee('Preferensi Anda telah diperbarui.');

    expect($member->refresh()->preferences->values)->toBe(['appearance' => 'dark']);
});
