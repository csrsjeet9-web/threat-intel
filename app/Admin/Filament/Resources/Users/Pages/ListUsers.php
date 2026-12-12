<?php

declare(strict_types=1);

namespace App\Admin\Filament\Resources\Users\Pages;

use App\Admin\Accounts\Invitations;
use App\Admin\Authorization\AdminGate;
use App\Admin\Filament\Concerns\AdminActions;
use App\Admin\Filament\Resources\Users\UserResource;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListUsers extends ListRecords
{
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        $gate = app(AdminGate::class);

        return [
            Action::make('invite')->label('Invite user')->icon(Heroicon::OutlinedEnvelope)
                ->visible(fn (): bool => $gate->can('users.invite'))
                ->modalDescription('Sends a single-use signed link that expires after '.config('admin-panel.invitations.expires_hours', 72).' hours.')
                ->schema([
                    TextInput::make('name')->required()->maxLength(255),
                    TextInput::make('email')->email()->required()->maxLength(255),
                    Select::make('roles')->multiple()->options(fn (): array => UserResource::roleOptions(null))
                        ->visible(fn (): bool => $gate->can('users.attributes')),
                    TextInput::make('tenant_id')->label('Tenant id')->integer()->minValue(1)
                        ->visible(fn (): bool => $gate->crossTenant($gate->admin())),
                    AdminActions::reasonField(),
                ])
                ->action(fn (array $data) => AdminActions::attempt(fn () => app(Invitations::class)->invite(
                    AdminActions::admin(),
                    AdminActions::reason($data),
                    (string) $data['email'],
                    (string) $data['name'],
                    array_values((array) ($data['roles'] ?? [])),
                    isset($data['tenant_id']) && $data['tenant_id'] !== '' ? (int) $data['tenant_id'] : null,
                ), 'Invitation sent')),
        ];
    }
}
