<?php

declare(strict_types=1);

namespace App\Admin\Filament\Resources\Users\RelationManagers;

use App\Admin\Accounts\AccountManager;
use App\Admin\Authorization\AdminGate;
use App\Admin\Contracts\AdminManageable;
use App\Admin\Filament\Concerns\AdminActions;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** Sanctum personal access tokens (only shown when the User model uses HasApiTokens). */
class TokensRelationManager extends RelationManager
{
    protected static string $relationship = 'tokens';

    protected static ?string $title = 'API tokens';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return $ownerRecord instanceof AdminManageable
            && method_exists($ownerRecord, 'tokens')
            && app(AdminGate::class)->can('users.tokens', $ownerRecord);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('name')
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('name'),
                TextColumn::make('abilities')->badge(),
                TextColumn::make('last_used_at')->dateTime()->placeholder('never'),
                TextColumn::make('expires_at')->dateTime()->placeholder('no expiry'),
                TextColumn::make('created_at')->dateTime(),
            ])
            ->recordActions([
                Action::make('revoke')->color('danger')->requiresConfirmation()
                    ->schema([AdminActions::reasonField()])
                    ->action(function (Model $record, array $data): void {
                        $owner = $this->getOwnerRecord();
                        $key = $record->getKey();
                        if ($owner instanceof AdminManageable && (is_int($key) || is_string($key))) {
                            AdminActions::attempt(fn () => app(AccountManager::class)->revokeToken(AdminActions::admin(), $owner, AdminActions::reason($data), $key), 'Token revoked');
                        }
                    }),
            ]);
    }
}
