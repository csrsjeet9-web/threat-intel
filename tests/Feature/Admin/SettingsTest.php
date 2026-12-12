<?php

use App\Admin\Filament\Pages\Settings;
use App\Admin\Models\AppSetting;
use App\Admin\Settings\SettingsRepository;
use App\Authorization\Models\AccessAuditLog;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Support\Admin\AdminFixtures;

uses(RefreshDatabase::class);

beforeEach(function () {
    AdminFixtures::boot();
    $this->settings = app(SettingsRepository::class);
});

it('returns typed defaults, caches, and invalidates the cache on save', function () {
    $admin = AdminFixtures::signIn(AdminFixtures::admin('security-admin'));
    expect($this->settings->get('security', 'password_min_length'))->toBe(12)
        ->and(Cache::has('admin-panel:settings'))->toBeTrue();

    $this->settings->save($admin, 'Policy review 2026', 'security', ['password_min_length' => '16']);

    expect(Cache::has('admin-panel:settings'))->toBeFalse()
        ->and(app(SettingsRepository::class)->get('security', 'password_min_length'))->toBe(16)
        ->and($this->settings->get('security', 'password_min_length'))->toBe(16);

    // A second process (fresh repository) reads the new value through the cache too.
    $this->app->forgetScopedInstances();
    expect(app(SettingsRepository::class)->get('security', 'password_min_length'))->toBe(16);
    expect(Password::defaults()->appliedRules()['min'])->toBe(16);
});

it('validates values against their type', function () {
    $admin = AdminFixtures::signIn(AdminFixtures::admin('security-admin'));

    expect(fn () => $this->settings->save($admin, 'Too short', 'security', ['password_min_length' => 3]))->toThrow(ValidationException::class);
    $config = AdminFixtures::signIn(AdminFixtures::admin('config-admin'));
    expect(fn () => $this->settings->save($config, 'Bad URL', 'general', ['terms_url' => 'javascript:alert(1)']))->toThrow(ValidationException::class);
});

it('stores secrets encrypted, never returns them to the form, and redacts them in the audit log', function () {
    $admin = AdminFixtures::signIn(AdminFixtures::admin('config-admin'));
    $this->settings->save($admin, 'New SMTP account', 'mail', ['smtp_password' => 'hunter2-very-secret']);

    $raw = AppSetting::query()->where('key', 'smtp_password')->value('value');
    expect($raw)->not->toContain('hunter2')
        ->and($this->settings->get('mail', 'smtp_password'))->toBe('hunter2-very-secret')
        ->and($this->settings->formState('mail')['smtp_password'])->toBeNull()
        ->and(json_encode(AccessAuditLog::query()->where('event', 'settings.updated')->sole()->after))->not->toContain('hunter2');

    // Saving again with an empty secret keeps it.
    $this->settings->save($admin, 'Rename sender', 'mail', ['smtp_password' => '', 'from_name' => 'Example']);
    expect($this->settings->get('mail', 'smtp_password'))->toBe('hunter2-very-secret');

    Livewire::test(Settings::class)
        ->assertDontSee('hunter2-very-secret')
        ->assertSet('data.mail.smtp_password', null)
        ->assertSee('stored');
});

it('saves from the page only the groups the admin may manage', function () {
    AdminFixtures::signIn(AdminFixtures::admin('config-admin'));

    Livewire::test(Settings::class)
        ->fillForm(['general.support_email' => 'help@example.test', 'reason' => 'Support moved'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(app(SettingsRepository::class)->get('general', 'support_email'))->toBe('help@example.test');

    // Security is read-only for config-admin: the service refuses it as well.
    expect(fn () => app(SettingsRepository::class)->save(auth('admin')->user(), 'Weaker passwords', 'security', ['password_min_length' => 8]))
        ->toThrow(AuthorizationException::class);
});

it('removes a stored secret on request', function () {
    $admin = AdminFixtures::signIn(AdminFixtures::admin('config-admin'));
    $this->settings->save($admin, 'Webhook on', 'integrations', ['slack_webhook_url' => 'https://hooks.example.test/x']);
    $this->settings->save($admin, 'Webhook off', 'integrations', [], ['slack_webhook_url']);

    expect($this->settings->hasSecret('integrations', 'slack_webhook_url'))->toBeFalse();
});
