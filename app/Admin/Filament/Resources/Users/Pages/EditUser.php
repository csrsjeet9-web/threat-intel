<?php

declare(strict_types=1);

namespace App\Admin\Filament\Resources\Users\Pages;

use App\Admin\Accounts\AccountManager;
use App\Admin\Authorization\AdminGate;
use App\Admin\Contracts\AdminManageable;
use App\Admin\Filament\Concerns\AdminActions;
use App\Admin\Filament\Resources\Users\UserResource;
use App\Authorization\Exceptions\AccessControlException;
use Filament\Actions\ActionGroup;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [ActionGroup::make(UserResource::accountActions(app(AdminGate::class)))->label('Account actions')->button()];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $record = $this->getRecord();
        if ($record instanceof AdminManageable) {
            $record->forgetAccessAttributes();
            $data['roles'] = array_values((array) ($record->accessSubjectAttributes()['roles'] ?? []));
        }
        $data['reason'] = null;

        return $data;
    }

    /**
     * Only the sections the admin may change are dehydrated (disabled fields are not).
     *
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        if (! $record instanceof AdminManageable) {
            return $record;
        }
        $admin = AdminActions::admin();
        $reason = AdminActions::reason($data);
        $gate = app(AdminGate::class);
        $manager = app(AccountManager::class);
        try {
            if (array_key_exists('email', $data) && $gate->allows($admin, 'users.update', $record)
                && ($data['email'] !== $record->getAttribute('email') || $data['name'] !== $record->getAttribute('name'))) {
                $manager->updateProfile($admin, $record, $reason, (string) $data['name'], (string) $data['email']);
            }
            if (array_key_exists('roles', $data) && $gate->allows($admin, 'users.attributes', $record)) {
                $attributes = [
                    'roles' => array_values(array_map(strval(...), (array) ($data['roles'] ?? []))),
                    'department' => isset($data['department']) && $data['department'] !== '' ? (string) $data['department'] : null,
                    'clearance' => (int) ($data['clearance'] ?? 0),
                ];
                if (array_key_exists('tenant_id', $data)) {
                    $attributes['tenant_id'] = $data['tenant_id'] === null || $data['tenant_id'] === '' ? null : (int) $data['tenant_id'];
                }
                $manager->updateAttributes($admin, $record, $reason, $attributes);
            }
        } catch (AccessControlException|AuthorizationException $e) {
            Notification::make()->danger()->title('Not saved')->body($e->getMessage())->send();

            throw new Halt;
        }

        return $record->refresh();
    }
}
