<?php

declare(strict_types=1);

namespace App\Admin\Filament\Resources\Users\RelationManagers;

use App\Admin\Accounts\AccountManager;
use App\Admin\Authorization\AdminGate;
use App\Admin\Contracts\AdminManageable;
use App\Admin\Filament\Concerns\AdminActions;
use App\Admin\Models\UserSession;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/** Sessions of the database session driver; the payload is never loaded. */
class SessionsRelationManager extends RelationManager
{
    protected static string $relationship = 'adminSessions';

    protected static ?string $title = 'Sessions';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return $ownerRecord instanceof AdminManageable
            && config('session.driver') === 'database'
            && Schema::hasTable('sessions')
            && app(AdminGate::class)->can('users.sessions', $ownerRecord);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('ip_address')
            ->modifyQueryUsing(fn ($query) => $query->select(['id', 'user_id', 'ip_address', 'user_agent', 'last_activity']))
            ->defaultSort('last_activity', 'desc')
            ->columns([
                TextColumn::make('ip_address')->label('IP'),
                TextColumn::make('user_agent')->limit(60)->tooltip(fn (UserSession $record): ?string => $record->user_agent),
                TextColumn::make('last_activity')->label('Last active')
                    ->formatStateUsing(fn (int $state): string => date('Y-m-d H:i:s', $state)),
                TextColumn::make('current')->badge()->state(fn (UserSession $record): ?string => $record->id === session()->getId() ? 'this browser' : null),
            ])
            ->headerActions([
                Action::make('revokeAll')->label('Revoke all')->color('danger')->requiresConfirmation()
                    ->schema([AdminActions::reasonField()])
                    ->action(function (array $data): void {
                        $owner = $this->getOwnerRecord();
                        if ($owner instanceof AdminManageable) {
                            AdminActions::attempt(fn () => app(AccountManager::class)->revokeSessions(AdminActions::admin(), $owner, AdminActions::reason($data)), 'All sessions revoked');
                        }
                    }),
            ])
            ->recordActions([
                Action::make('revoke')->color('danger')->requiresConfirmation()
                    ->schema([AdminActions::reasonField()])
                    ->action(function (UserSession $record, array $data): void {
                        $owner = $this->getOwnerRecord();
                        if ($owner instanceof AdminManageable) {
                            AdminActions::attempt(fn () => app(AccountManager::class)->revokeSessions(AdminActions::admin(), $owner, AdminActions::reason($data), $record->id), 'Session revoked');
                        }
                    }),
            ]);
    }
}
