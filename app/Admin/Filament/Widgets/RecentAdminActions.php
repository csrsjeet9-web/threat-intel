<?php

declare(strict_types=1);

namespace App\Admin\Filament\Widgets;

use App\Admin\Authorization\AdminGate;
use App\Authorization\Models\AccessAuditLog;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

class RecentAdminActions extends TableWidget
{
    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = 'full';

    protected static ?string $heading = 'Recent admin actions';

    public static function canView(): bool
    {
        return app(AdminGate::class)->can('audit.view');
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(AccessAuditLog::query()->latest('id'))
            ->paginated([10])
            ->columns([
                TextColumn::make('created_at')->dateTime(),
                TextColumn::make('actor_id')->label('Actor'),
                TextColumn::make('event')->badge(),
                TextColumn::make('target_type')->label('Target')->formatStateUsing(fn (AccessAuditLog $record): string => $record->target_type.'#'.($record->target_id ?? '')),
                TextColumn::make('reason')->limit(60),
            ]);
    }
}
