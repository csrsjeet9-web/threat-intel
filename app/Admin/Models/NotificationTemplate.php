<?php

declare(strict_types=1);

namespace App\Admin\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * An admin-editable email template. The key must be defined in
 * config('admin-panel.templates'), which also lists its placeholders.
 * Rendered by App\Admin\Templates\TemplateRenderer (never by Blade).
 *
 * @property int $id
 * @property string $key
 * @property string $subject
 * @property string $body
 * @property bool $enabled
 * @property string|null $updated_by
 */
#[Fillable(['key', 'subject', 'body', 'enabled'])]
#[Table(name: 'notification_templates')]
class NotificationTemplate extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['enabled' => 'boolean'];
    }
}
