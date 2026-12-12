<?php

use App\Admin\Templates\TemplateAdmin;
use App\Admin\Templates\TemplatedMail;
use App\Admin\Templates\TemplateRenderer;
use App\Authorization\Models\AccessAuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Tests\Support\Admin\AdminFixtures;

uses(RefreshDatabase::class);

beforeEach(function () {
    AdminFixtures::boot();
    $this->renderer = app(TemplateRenderer::class);
});

it('escapes placeholder values in HTML', function () {
    $out = $this->renderer->renderString('user.invitation', 'Hi {{ name }}', 'Hello **{{ name }}**', ['name' => '<script>alert(1)</script>"']);

    expect($out->html)->not->toContain('<script>')->toContain('&lt;script&gt;alert(1)&lt;/script&gt;&quot;')
        ->and($out->subject)->toBe('Hi <script>alert(1)</script>"');   // plain-text header, not HTML
});

it('never lets a value become a dangerous link', function () {
    $out = $this->renderer->renderString('user.invitation', 's', '[go]({{ action_url }}) [me]({{ name }}) [x](https://e.test/?q={{ name }})', [
        'action_url' => 'javascript:alert(1)',
        'name' => 'javascript:alert(2)',
    ]);

    expect($out->html)->not->toContain('javascript:')
        ->toContain('href="#"')
        ->toContain('https://e.test/?q=javascript%3Aalert%282%29');
});

it('strips raw HTML written into the template body', function () {
    $out = $this->renderer->renderString('user.invitation', 's', "<img src=x onerror=alert(1)>\n\nStill **ok** <span onclick=\"x()\">here</span>\n\n<script>alert(1)</script>", []);

    expect($out->html)->not->toContain('<img')->not->toContain('<script')->not->toContain('onclick')->toContain('<strong>ok</strong>');
});

it('rejects unknown placeholders and Blade syntax on save', function (string $body) {
    $admin = AdminFixtures::signIn(AdminFixtures::admin('config-admin'));

    expect(fn () => app(TemplateAdmin::class)->save($admin, 'Edit copy', 'user.invitation', 'Subject', $body))->toThrow(ValidationException::class);
})->with([
    'unknown' => 'Hello {{ password }}',
    'expression' => 'Hello {{ $user->password }}',
    'raw echo' => 'Hello {!! $x !!}',
    'php' => 'Hello <?php echo 1 ?>',
]);

it('saves, audits and test-sends only to the acting admin', function () {
    Mail::fake();
    $admin = AdminFixtures::signIn(AdminFixtures::admin('config-admin'));
    app(TemplateAdmin::class)->save($admin, 'Friendlier copy', 'user.invitation', 'Join {{ app_name }}', 'Hi {{ name }}, [join]({{ action_url }})');

    expect($this->renderer->render('user.invitation', ['name' => 'Bo', 'app_name' => 'X', 'action_url' => 'https://x.test/i'])->subject)->toBe('Join X')
        ->and(AccessAuditLog::query()->where('event', 'template.updated')->value('reason'))->toBe('Friendlier copy');

    app(TemplateAdmin::class)->sendTest($admin, 'user.invitation', 'Join {{ app_name }}', 'Hi {{ name }}');
    Mail::assertSent(TemplatedMail::class, fn (TemplatedMail $m) => $m->hasTo($admin->email) && count($m->to) === 1);
});
