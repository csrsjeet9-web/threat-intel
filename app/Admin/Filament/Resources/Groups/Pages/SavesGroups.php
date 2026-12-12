<?php

declare(strict_types=1);

namespace App\Admin\Filament\Resources\Groups\Pages;

use App\Admin\AccessControl\GroupAdmin;
use App\Admin\Filament\Concerns\AdminActions;
use App\Authorization\Exceptions\AccessControlException;
use App\Authorization\Models\AccessGroup;
use Filament\Notifications\Notification;
use Filament\Support\Exceptions\Halt;
use Illuminate\Auth\Access\AuthorizationException;
use InvalidArgumentException;

trait SavesGroups
{
    /**
     * @param  array<string, mixed>  $data
     */
    protected function saveGroup(?AccessGroup $group, array $data): AccessGroup
    {
        try {
            return app(GroupAdmin::class)->save(AdminActions::admin(), AdminActions::reason($data), $group, [
                'kind' => (string) ($data['kind'] ?? $group?->kind),
                'slug' => (string) ($data['slug'] ?? $group?->slug),
                'name' => (string) ($data['name'] ?? $group?->name),
                ...(array_key_exists('tenant_id', $data) ? ['tenant_id' => $data['tenant_id'] === '' ? null : $data['tenant_id']] : []),
            ]);
        } catch (AccessControlException|AuthorizationException|InvalidArgumentException $e) {
            Notification::make()->danger()->title('Not saved')->body($e->getMessage())->send();

            throw new Halt;
        }
    }
}
