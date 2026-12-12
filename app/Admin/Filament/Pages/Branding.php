<?php

declare(strict_types=1);

namespace App\Admin\Filament\Pages;

use App\Admin\Authorization\AdminGate;
use App\Admin\Branding\Branding as BrandingService;
use App\Admin\Filament\Concerns\AdminActions;
use App\Admin\Filament\Concerns\AdminPageAccess;
use App\Admin\Settings\SettingsRepository;
use App\Authorization\Exceptions\AccessControlException;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/**
 * Name, primary colour, logo and favicon for the panel and the main app.
 * Uploads are limited by type (no SVG) and size in the field, then re-checked
 * from disk by the Branding service before they are used.
 *
 * @property-read Schema $form
 */
class Branding extends Page
{
    use AdminPageAccess;

    protected static string $adminPermission = 'branding.manage';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPaintBrush;

    protected static string|UnitEnum|null $navigationGroup = 'Configuration';

    protected static ?int $navigationSort = 31;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(): void
    {
        $settings = app(SettingsRepository::class);
        $this->form->fill([
            'app_name' => $settings->get('branding', 'app_name'),
            'primary_color' => $settings->get('branding', 'primary_color'),
            'logo' => null,
            'favicon' => null,
            'reason' => null,
        ]);
    }

    public function form(Schema $schema): Schema
    {
        $service = app(BrandingService::class);
        $kb = fn (string $key): int => (int) config("admin-panel.branding.{$key}");

        return $schema->statePath('data')->components([
            Section::make()->columns(2)->schema([
                TextInput::make('app_name')->label('Application name')->maxLength(60),
                ColorPicker::make('primary_color')->label('Primary colour')->hex()->regex('/^#[0-9a-fA-F]{6}$/'),
                FileUpload::make('logo')->label('Logo (PNG, JPEG or WebP, max '.$kb('logo_max_kb').' KB)')
                    ->disk($service->disk())->directory($service->directory())->visibility('public')
                    ->acceptedFileTypes((array) config('admin-panel.branding.logo_mimes'))
                    ->maxSize($kb('logo_max_kb'))
                    ->getUploadedFileNameForStorageUsing(fn (): string => 'logo-'.bin2hex(random_bytes(16)))
                    ->helperText($service->logoUrl() !== null ? 'A logo is set; upload to replace it.' : null),
                FileUpload::make('favicon')->label('Favicon (PNG or ICO, max '.$kb('favicon_max_kb').' KB)')
                    ->disk($service->disk())->directory($service->directory())->visibility('public')
                    ->acceptedFileTypes((array) config('admin-panel.branding.favicon_mimes'))
                    ->maxSize($kb('favicon_max_kb'))
                    ->getUploadedFileNameForStorageUsing(fn (): string => 'favicon-'.bin2hex(random_bytes(16))),
            ]),
            Section::make()->schema([AdminActions::reasonField()]),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([Actions::make([Action::make('save')->label('Save branding')->submit('save')])]),
        ]);
    }

    public function save(): void
    {
        $state = $this->form->getState();
        $admin = AdminActions::admin();
        $reason = AdminActions::reason($state);
        $service = app(BrandingService::class);
        try {
            app(AdminGate::class)->authorize($admin, 'branding.manage');
            app(SettingsRepository::class)->save($admin, $reason, 'branding', [
                'app_name' => $state['app_name'] ?? null,
                'primary_color' => $state['primary_color'] ?? null,
            ]);
            foreach (['logo', 'favicon'] as $kind) {
                $path = $state[$kind] ?? null;
                if (is_string($path) && $path !== '') {
                    try {
                        $service->useStoredFile($admin, $reason, $kind, $path);
                    } catch (ValidationException $e) {
                        Storage::disk($service->disk())->delete($path);

                        throw ValidationException::withMessages(["data.{$kind}" => $e->validator->errors()->all()]);
                    }
                }
            }
        } catch (AccessControlException|AuthorizationException $e) {
            Notification::make()->danger()->title('Not saved')->body($e->getMessage())->send();

            return;
        }
        Notification::make()->success()->title('Branding saved')->send();
        $this->mount();
    }
}
