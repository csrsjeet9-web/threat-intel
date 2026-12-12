<?php

declare(strict_types=1);

namespace App\Admin\Filament\Resources\Policies\Pages;

use App\Admin\Filament\Resources\Policies\AccessPolicyResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListAccessPolicies extends ListRecords
{
    protected static string $resource = AccessPolicyResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
