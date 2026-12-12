<?php

declare(strict_types=1);

namespace App\Admin\Templates;

use App\Admin\Audit\AdminAudit;
use App\Admin\Authorization\AdminGate;
use App\Admin\Models\NotificationTemplate;
use App\Authorization\Contracts\AccessSubject;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/**
 * Save, preview and test-send templates. A test mail only ever goes to the
 * acting admin's own address (the panel is not a mail relay).
 */
final class TemplateAdmin
{
    public function __construct(
        private readonly AdminGate $gate,
        private readonly AdminAudit $audit,
        private readonly TemplateRenderer $renderer,
    ) {}

    public function save(AccessSubject $admin, string $reason, string $key, string $subject, string $body, bool $enabled = true): NotificationTemplate
    {
        $this->gate->authorize($admin, 'templates.manage');
        $errors = $this->renderer->validate($key, $subject, $body);
        if ($errors !== []) {
            throw ValidationException::withMessages(['body' => $errors]);
        }
        $existing = NotificationTemplate::query()->where('key', $key)->first();
        $before = $existing === null ? null : ['subject' => $existing->subject, 'body' => $existing->body, 'enabled' => $existing->enabled];

        /** @var NotificationTemplate $template */
        $template = $this->audit->write($admin, $reason, 'template.updated', 'notification_templates', $key, $before,
            ['subject' => $subject, 'body' => $body, 'enabled' => $enabled],
            function () use ($admin, $key, $subject, $body, $enabled): NotificationTemplate {
                $template = NotificationTemplate::query()->firstOrNew(['key' => $key]);
                $template->forceFill(['subject' => $subject, 'body' => $body, 'enabled' => $enabled, 'updated_by' => $admin->accessSubjectId()])->save();

                return $template;
            });

        return $template;
    }

    public function preview(AccessSubject $admin, string $key, string $subject, string $body): RenderedTemplate
    {
        $this->gate->authorize($admin, 'templates.view');
        $errors = $this->renderer->validate($key, $subject, $body);
        if ($errors !== []) {
            throw ValidationException::withMessages(['body' => $errors]);
        }

        return $this->renderer->renderString($key, $subject, $body, (array) ($this->renderer->definition($key)['sample'] ?? []));
    }

    public function sendTest(AccessSubject&Model $admin, string $key, string $subject, string $body): void
    {
        $this->gate->authorize($admin, 'templates.manage');
        $rendered = $this->preview($admin, $key, $subject, $body);
        $email = (string) $admin->getAttribute('email');
        $this->audit->write($admin, 'Test send of template '.$key, 'template.test_sent', 'notification_templates', $key, null, ['to' => 'self'],
            fn () => Mail::to($email)->send(new TemplatedMail($rendered)));
    }
}
