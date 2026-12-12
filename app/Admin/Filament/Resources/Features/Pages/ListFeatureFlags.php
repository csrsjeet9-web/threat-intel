<?php

declare(strict_types=1);

namespace App\Admin\Filament\Resources\Features\Pages;

use App\Admin\Features\FeatureFlags;
use App\Admin\Filament\Concerns\AdminActions;
use App\Admin\Filament\Resources\Features\FeatureFlagResource;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Utilities\Get;

class ListFeatureFlags extends ListRecords
{
    protected static string $resource = FeatureFlagResource::class;

    protected function getHeaderActions(): array
    {
        $flags = app(FeatureFlags::class);
        $names = array_keys($flags->definitions());

        return [
            Action::make('set')->label('Set flag')
                ->schema([
                    Select::make('feature')->options(array_combine($names, $names))->required(),
                    Select::make('scope_type')->label('For')->options(['global' => 'Everyone', 'tenant' => 'One tenant', 'user' => 'One user'])->default('global')->required()->live(),
                    TextInput::make('scope_id')->label(fn (Get $get): string => $get('scope_type') === 'user' ? 'User id' : 'Tenant id')
                        ->visible(fn (Get $get): bool => $get('scope_type') !== 'global')->required()->maxLength(64),
                    Toggle::make('active')->label('On')->default(true),
                    AdminActions::reasonField(),
                ])
                ->action(fn (array $data) => AdminActions::attempt(fn () => $flags->set(
                    AdminActions::admin(),
                    AdminActions::reason($data),
                    (string) $data['feature'],
                    (string) $data['scope_type'],
                    isset($data['scope_id']) ? (string) $data['scope_id'] : null,
                    (bool) ($data['active'] ?? false),
                ), 'Flag updated')),
        ];
    }
}
