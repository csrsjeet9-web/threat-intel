<?php

declare(strict_types=1);

namespace App\Admin\Filament\Pages;

use App\Admin\Authorization\AdminGate;
use App\Admin\Filament\Concerns\AdminActions;
use App\Admin\Filament\Concerns\AdminPageAccess;
use App\Admin\Models\NotificationTemplate;
use App\Admin\Templates\TemplateAdmin;
use App\Admin\Templates\TemplateRenderer;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/**
 * Email/notification templates declared in config('admin-panel.templates'),
 * editable here. Placeholders are {{ name }}; nothing is ever compiled as Blade.
 */
class EmailTemplates extends Page implements HasTable
{
    use AdminPageAccess;
    use InteractsWithTable;

    protected static string $adminPermission = 'templates.view';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedEnvelope;

    protected static string|UnitEnum|null $navigationGroup = 'Configuration';

    protected static ?string $navigationLabel = 'Email templates';

    protected static ?int $navigationSort = 33;

    protected string $view = 'admin-panel.filament.email-templates';

    public function table(Table $table): Table
    {
        $renderer = app(TemplateRenderer::class);
        $gate = app(AdminGate::class);

        return $table
            ->records(fn (): array => $this->rows())
            ->columns([
                TextColumn::make('name'),
                TextColumn::make('key')->fontFamily('mono'),
                TextColumn::make('subject')->limit(60),
                TextColumn::make('placeholders')->badge(),
                IconColumn::make('customised')->boolean(),
                IconColumn::make('enabled')->boolean(),
            ])
            ->recordActions([
                Action::make('preview')->icon(Heroicon::OutlinedEye)->modalSubmitAction(false)
                    ->modalContent(fn (array $record) => view('admin-panel.filament.template-preview', [
                        'rendered' => app(TemplateAdmin::class)->preview(AdminActions::admin(), (string) $record['key'], (string) $record['subject'], (string) $record['body']),
                    ])),
                Action::make('edit')->icon(Heroicon::OutlinedPencilSquare)
                    ->visible(fn (): bool => $gate->can('templates.manage'))
                    ->fillForm(fn (array $record): array => ['subject' => $record['subject'], 'body' => $record['body'], 'enabled' => $record['enabled']])
                    ->schema(fn (array $record): array => [
                        TextInput::make('subject')->required()->maxLength(255),
                        Textarea::make('body')->required()->rows(12)->maxLength(TemplateRenderer::MAX_BODY)
                            ->helperText('Markdown. Placeholders: '.implode(', ', array_map(fn (string $p): string => '{{ '.$p.' }}', array_keys($renderer->placeholders((string) $record['key'])))).'. Raw HTML is removed.'),
                        Toggle::make('enabled')->default(true),
                        AdminActions::reasonField(),
                    ])
                    ->action(fn (array $record, array $data) => AdminActions::attempt(fn () => app(TemplateAdmin::class)->save(
                        AdminActions::admin(), AdminActions::reason($data), (string) $record['key'], (string) $data['subject'], (string) $data['body'], (bool) ($data['enabled'] ?? true),
                    ), 'Template saved')),
                Action::make('sendTest')->label('Send test to me')->icon(Heroicon::OutlinedPaperAirplane)
                    ->visible(fn (): bool => $gate->can('templates.manage'))
                    ->requiresConfirmation()->modalDescription('Renders the template with sample data and sends it to your own address.')
                    ->action(fn (array $record) => AdminActions::attempt(function () use ($record): void {
                        $admin = AdminActions::admin();
                        if (! $admin instanceof Model) {
                            throw ValidationException::withMessages(['email' => 'No address.']);
                        }
                        app(TemplateAdmin::class)->sendTest($admin, (string) $record['key'], (string) $record['subject'], (string) $record['body']);
                    }, 'Test mail sent')),
            ]);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function rows(): array
    {
        $renderer = app(TemplateRenderer::class);
        $stored = NotificationTemplate::query()->get()->keyBy('key');
        $rows = [];
        foreach ($renderer->definitions() as $key => $definition) {
            $template = $stored->get($key);
            $rows[$key] = [
                'key' => $key,
                'name' => (string) ($definition['name'] ?? $key),
                'subject' => $template->subject ?? (string) ($definition['subject'] ?? ''),
                'body' => $template->body ?? (string) ($definition['body'] ?? ''),
                'placeholders' => array_keys((array) ($definition['placeholders'] ?? [])),
                'customised' => $template !== null,
                'enabled' => $template->enabled ?? true,
            ];
        }

        return $rows;
    }
}
