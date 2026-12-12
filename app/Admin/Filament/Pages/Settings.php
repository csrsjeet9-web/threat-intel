<?php

declare(strict_types=1);

namespace App\Admin\Filament\Pages;

use App\Admin\Authorization\AdminGate;
use App\Admin\Filament\Concerns\AdminActions;
use App\Admin\Filament\Concerns\AdminPageAccess;
use App\Admin\Settings\SettingsRepository;
use App\Authorization\Exceptions\AccessControlException;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Auth\Access\AuthorizationException;
use UnitEnum;

/**
 * Typed settings, one tab per group. Groups the admin may not manage are shown
 * read-only. Secret fields are write-only: they are never filled, an empty
 * value keeps the stored secret, and "Remove" clears it.
 *
 * @property-read Schema $form
 */
class Settings extends Page
{
    use AdminPageAccess;

    protected static string $adminPermission = 'settings.view';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static string|UnitEnum|null $navigationGroup = 'Configuration';

    protected static ?int $navigationSort = 30;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(): void
    {
        $this->fillForm();
    }

    public function form(Schema $schema): Schema
    {
        $settings = app(SettingsRepository::class);
        $gate = app(AdminGate::class);
        $tabs = [];
        foreach ($settings->groups() as $name => $group) {
            if ($group['hidden']) {
                continue;
            }
            $readOnly = ! $gate->can($group['permission']);
            $fields = [];
            foreach ($group['fields'] as $key => $field) {
                array_push($fields, ...$this->fieldsFor($name, (string) $key, $field, $readOnly, $settings));
            }
            $tabs[] = Tab::make($group['label'])->schema($fields)
                ->badge($readOnly ? 'read-only' : null);
        }

        return $schema->statePath('data')->components([
            Tabs::make('groups')->tabs($tabs)->persistTabInQueryString(),
            Section::make()->schema([AdminActions::reasonField()]),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([Actions::make([Action::make('save')->label('Save settings')->submit('save')])]),
        ]);
    }

    public function save(): void
    {
        $state = $this->form->getState();
        $admin = AdminActions::admin();
        $settings = app(SettingsRepository::class);
        $gate = app(AdminGate::class);
        $reason = AdminActions::reason($state);
        try {
            foreach ($settings->groups() as $name => $group) {
                if ($group['hidden'] || ! isset($state[$name]) || ! is_array($state[$name]) || ! $gate->can($group['permission'])) {
                    continue;
                }
                $values = $state[$name];
                $clear = array_keys(array_filter((array) ($values['__clear'] ?? [])));
                unset($values['__clear']);
                $settings->save($admin, $reason, $name, $values, array_map(strval(...), $clear));
            }
        } catch (AccessControlException|AuthorizationException $e) {
            Notification::make()->danger()->title('Not saved')->body($e->getMessage())->send();

            return;
        }
        Notification::make()->success()->title('Settings saved')->send();
        $this->fillForm();
    }

    private function fillForm(): void
    {
        $settings = app(SettingsRepository::class);
        $state = ['reason' => null];
        foreach ($settings->groups() as $name => $group) {
            if (! $group['hidden']) {
                $state[$name] = $settings->formState($name);
            }
        }
        $this->form->fill($state);
    }

    /**
     * @param  array<string, mixed>  $field
     * @return list<Field>
     */
    private function fieldsFor(string $group, string $key, array $field, bool $readOnly, SettingsRepository $settings): array
    {
        $label = (string) ($field['label'] ?? $key);
        $path = "{$group}.{$key}";
        $rules = SettingsRepository::rulesFor($field);
        $component = match ($field['type'] ?? 'string') {
            'bool' => Toggle::make($path),
            'int' => TextInput::make($path)->integer(),
            'text' => Textarea::make($path)->rows(4),
            'select' => Select::make($path)->options((array) ($field['options'] ?? [])),
            'email' => TextInput::make($path)->email(),
            'url' => TextInput::make($path)->url(),
            'color' => TextInput::make($path)->type('color'),
            'secret' => TextInput::make($path)->password()->autocomplete('new-password')
                ->placeholder($settings->hasSecret($group, $key) ? '•••••••• stored — type to replace' : 'not set')
                ->helperText('Write-only: the stored value is never shown.'),
            default => TextInput::make($path),
        };
        $component->label($label)->rules(array_values(array_filter($rules, fn ($r): bool => $r !== 'required')))->disabled($readOnly);
        if (($field['type'] ?? null) === 'int') {
            $component->required();
        }
        $fields = [$component];
        if (($field['type'] ?? null) === 'secret' && $settings->hasSecret($group, $key)) {
            $fields[] = Toggle::make("{$group}.__clear.{$key}")->label("Remove stored {$label}")->disabled($readOnly);
        }

        return $fields;
    }
}
