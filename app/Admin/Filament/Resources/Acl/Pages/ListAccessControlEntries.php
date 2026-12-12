<?php

declare(strict_types=1);

namespace App\Admin\Filament\Resources\Acl\Pages;

use App\Admin\AccessControl\AclAdmin;
use App\Admin\AccessControl\Simulator;
use App\Admin\Authorization\AdminArea;
use App\Admin\Authorization\AdminGate;
use App\Admin\Filament\Concerns\AdminActions;
use App\Admin\Filament\Resources\Acl\AccessControlEntryResource;
use App\Authorization\Effect;
use App\Authorization\Models\AccessControlEntry;
use App\Authorization\Permissions;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\ListRecords;

class ListAccessControlEntries extends ListRecords
{
    protected static string $resource = AccessControlEntryResource::class;

    protected function getHeaderActions(): array
    {
        $types = array_diff_key(app(Simulator::class)->resourceTypes(), [AdminArea::TYPE => true]);
        $permissions = array_keys(app(Permissions::class)->map());

        return [
            Action::make('grant')->label('Grant access')
                ->visible(fn (): bool => app(AdminGate::class)->can('acl.manage'))
                ->modalDescription('Delegated grant: you need "share" on the record and can only grant what you hold.')
                ->schema([
                    Select::make('resource_type')->options($types)->required(),
                    TextInput::make('resource_id')->required()->maxLength(64),
                    Select::make('principal_type')->options(array_combine(AccessControlEntry::PRINCIPAL_TYPES, AccessControlEntry::PRINCIPAL_TYPES))->required()->default('user'),
                    TextInput::make('principal_id')->required()->maxLength(64)->helperText('User id, or role/group slug.'),
                    CheckboxList::make('permissions')->options(array_combine($permissions, $permissions))->required()->columns(3),
                    Select::make('effect')->options(['allow' => 'Allow', 'deny' => 'Deny'])->default('allow')->required(),
                    DateTimePicker::make('expires_at')->label('Expires (optional)')->minDate(now()),
                    AdminActions::reasonField(),
                ])
                ->action(fn (array $data) => AdminActions::attempt(fn () => app(AclAdmin::class)->grant(
                    AdminActions::admin(),
                    AdminActions::reason($data),
                    (string) $data['resource_type'],
                    (string) $data['resource_id'],
                    (string) $data['principal_type'],
                    (string) $data['principal_id'],
                    array_values(array_map(strval(...), (array) $data['permissions'])),
                    Effect::from((string) $data['effect']),
                    filled($data['expires_at'] ?? null) ? CarbonImmutable::parse((string) $data['expires_at']) : null,
                ), 'Access granted')),
        ];
    }
}
