<?php

declare(strict_types=1);

namespace App\Admin\Filament\Resources\Groups\Pages;

use App\Admin\Filament\Resources\Groups\AccessGroupResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListAccessGroups extends ListRecords
{
    protected static string $resource = AccessGroupResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
