<?php

declare(strict_types=1);

namespace App\Admin\Filament\Resources\Logs;

use App\Admin\Filament\Concerns\AuthorizesWithAdminGate;
use App\Admin\Filament\Resources\Logs\Pages\ListAuditLogs;
use App\Authorization\Models\AccessAuditLog;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\CodeEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Read-only view of access_audit_logs (append-only; no edit or delete exists). */
class AuditLogResource extends Resource
{
    use AuthorizesWithAdminGate;

    protected static ?string $model = AccessAuditLog::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static string|UnitEnum|null $navigationGroup = 'Monitoring';

    protected static ?string $navigationLabel = 'Audit log';

    protected static ?string $slug = 'audit-log';

    protected static ?int $navigationSort = 40;

    protected static function adminPermissions(): array
    {
        return ['viewAny' => 'audit.view', 'view' => 'audit.view'];
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextEntry::make('created_at')->dateTime(),
            TextEntry::make('event'),
            TextEntry::make('actor_id')->label('Actor'),
            TextEntry::make('target_type')->formatStateUsing(fn (AccessAuditLog $record): string => $record->target_type.'#'.($record->target_id ?? '')),
            TextEntry::make('reason')->columnSpanFull()->placeholder('none given'),
            TextEntry::make('ip')->label('IP'),
            CodeEntry::make('before')->state(fn (AccessAuditLog $record): string => (string) json_encode($record->before, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES))->columnSpanFull(),
            CodeEntry::make('after')->state(fn (AccessAuditLog $record): string => (string) json_encode($record->after, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES))->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->dateTime()->sortable(),
                TextColumn::make('actor_id')->label('Actor')->searchable(),
                TextColumn::make('event')->badge()->searchable(),
                TextColumn::make('target_type')->label('Target')->formatStateUsing(fn (AccessAuditLog $record): string => $record->target_type.'#'.($record->target_id ?? '')),
                TextColumn::make('reason')->limit(50)->searchable(),
                TextColumn::make('ip')->label('IP')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters(self::filters())
            ->recordActions([ViewAction::make()]);
    }

    /**
     * @return list<Filter|SelectFilter>
     */
    public static function filters(): array
    {
        return [
            SelectFilter::make('event')->options(fn (): array => AccessAuditLog::query()->distinct()->orderBy('event')->pluck('event', 'event')->all()),
            Filter::make('actor')->schema([TextInput::make('actor_id')->label('Actor id')])
                ->query(fn (Builder $q, array $data): Builder => $q->when(filled($data['actor_id'] ?? null), fn (Builder $q) => $q->where('actor_id', (string) $data['actor_id']))),
            Filter::make('target')->schema([TextInput::make('target_type'), TextInput::make('target_id')])
                ->query(fn (Builder $q, array $data): Builder => $q
                    ->when(filled($data['target_type'] ?? null), fn (Builder $q) => $q->where('target_type', $data['target_type']))
                    ->when(filled($data['target_id'] ?? null), fn (Builder $q) => $q->where('target_id', (string) $data['target_id']))),
            self::dateFilter(),
        ];
    }

    public static function dateFilter(): Filter
    {
        return Filter::make('created_at')->schema([DatePicker::make('from'), DatePicker::make('until')])
            ->query(fn (Builder $q, array $data): Builder => $q
                ->when(filled($data['from'] ?? null), fn (Builder $q) => $q->whereDate('created_at', '>=', $data['from']))
                ->when(filled($data['until'] ?? null), fn (Builder $q) => $q->whereDate('created_at', '<=', $data['until'])));
    }

    public static function getPages(): array
    {
        return ['index' => ListAuditLogs::route('/')];
    }
}
