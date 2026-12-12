<?php

use App\Admin\Branding\Branding;
use App\Admin\Filament\Pages\Branding as BrandingPage;
use App\Admin\Settings\SettingsRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Support\Admin\AdminFixtures;

uses(RefreshDatabase::class);

beforeEach(function () {
    AdminFixtures::boot();
    Storage::fake('public');
    $this->admin = AdminFixtures::signIn(AdminFixtures::admin('config-admin'));
});

function png(): UploadedFile
{
    return UploadedFile::fake()->image('logo.png', 120, 40);
}

it('accepts a small PNG logo and stores it under a random name', function () {
    $path = app(Branding::class)->storeUpload($this->admin, 'New logo', 'logo', png());

    expect($path)->toStartWith('branding/logo-')->not->toContain('logo.png');
    Storage::disk('public')->assertExists($path);
    expect(app(Branding::class)->logoUrl())->toContain($path);
});

it('rejects SVG, oversized files and files whose content is not an image', function (UploadedFile $file) {
    expect(fn () => app(Branding::class)->storeUpload($this->admin, 'New logo', 'logo', $file))->toThrow(ValidationException::class);
    expect(Storage::disk('public')->allFiles())->toBe([]);
})->with([
    'svg' => fn () => UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'),
    'svg renamed to png' => fn () => UploadedFile::fake()->createWithContent('logo.png', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'),
    'html renamed to png' => fn () => UploadedFile::fake()->createWithContent('logo.png', '<html><script>alert(1)</script></html>'),
    'too big' => fn () => UploadedFile::fake()->image('big.png', 3000, 3000)->size(2048),
]);

it('rejects an SVG upload from the branding page', function () {
    Livewire::test(BrandingPage::class)
        ->fillForm(['logo' => UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>'), 'reason' => 'New logo'])
        ->call('save')
        ->assertHasFormErrors(['logo']);

    expect(app(SettingsRepository::class)->get('branding', 'logo_path'))->toBeNull();
});

it('applies name and colour to the panel and the main app', function () {
    Livewire::test(BrandingPage::class)
        ->fillForm(['app_name' => 'Acme Portal', 'primary_color' => '#FF5500', 'reason' => 'Rebrand'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(app(Branding::class)->name())->toBe('Acme Portal')
        ->and(app(Branding::class)->primaryColor())->toBe('#ff5500');
    expect(Blade::render('<x-admin-panel.branding-head />'))->toContain('--color-accent: #ff5500');
    $this->get('/admin')->assertSee('Acme Portal');
});

it('refuses a colour that is not #rrggbb', function () {
    expect(fn () => app(SettingsRepository::class)->save($this->admin, 'Inject', 'branding', ['primary_color' => 'red;}</style><script>']))
        ->toThrow(ValidationException::class);
});
