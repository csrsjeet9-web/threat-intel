<?php

declare(strict_types=1);

namespace App\Admin\Filament\Widgets;

use App\Admin\Authorization\AdminGate;
use App\Admin\Models\AdminImpersonation;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

class RecentImpersonations extends TableWidget
{
    protected static ?int $sort = 3;

    protected int|string|array $columnSpan = 'full';

    protected static ?string $heading = 'Impersonations';

    public static function canView(): bool
    {
        return app(AdminGate::class)->can('audit.view');
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(AdminImpersonation::query()->latest('id'))
            ->paginated([5])
            ->columns([
                TextColumn::make('started_at')->dateTime(),
                TextColumn::make('impersonator_id')->label('Admin'),
                TextColumn::make('impersonated_id')->label('As user'),
                TextColumn::make('reason')->limit(50),
                TextColumn::make('expires_at')->dateTime(),
                TextColumn::make('end_reason')->badge()->placeholder('active'),
            ]);
    }
}
