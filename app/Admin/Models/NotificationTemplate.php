<?php

declare(strict_types=1);

namespace App\Admin\Models;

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
class NotificationTemplate extends Model
{
    protected $table = 'notification_templates';

    protected $fillable = ['key', 'subject', 'body', 'enabled'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['enabled' => 'boolean'];
    }
}
