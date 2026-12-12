<?php

declare(strict_types=1);

namespace App\Admin\Filament\Resources\Logs\Pages;

use App\Admin\Authorization\AdminGate;
use App\Admin\Filament\Concerns\AdminActions;
use App\Admin\Monitoring\CsvExport;
use App\Authorization\AuditTrail;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * "Export CSV" of the currently filtered table. Needs audit.export; the export
 * itself is audited (event log.exported, with the filters used).
 */
trait ExportsCsv
{
    /**
     * @return list<string>
     */
    abstract protected function csvHeader(): array;

    /**
     * @return list<mixed>
     */
    abstract protected function csvRow(Model $record): array;

    protected function exportAction(string $name): Action
    {
        return Action::make('export')->label('Export CSV')->icon(Heroicon::OutlinedArrowDownTray)
            ->visible(fn (): bool => app(AdminGate::class)->can('audit.export'))
            ->action(fn (): StreamedResponse => $this->exportCsv($name));
    }

    public function exportCsv(string $name): StreamedResponse
    {
        $gate = app(AdminGate::class);
        $gate->authorize($gate->admin(), 'audit.export');
        /** @var Builder<Model> $query */
        $query = $this->getFilteredSortedTableQuery() ?? $this->getFilteredTableQuery();
        $query = $query->reorder();
        $admin = AdminActions::admin();
        app(AuditTrail::class)->as($admin, 'CSV export', fn () => app(AuditTrail::class)->record('log.exported', $name, null, null, ['filters' => $this->tableFilters]));

        return CsvExport::download($name.'-'.now()->format('Ymd-His').'.csv', $query, $this->csvHeader(), fn (Model $m): array => $this->csvRow($m));
    }
}
