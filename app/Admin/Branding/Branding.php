<?php

declare(strict_types=1);

namespace App\Admin\Branding;

use App\Admin\Settings\SettingsRepository;
use App\Authorization\Contracts\AccessSubject;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Filesystem\Factory as FilesystemFactory;
use Illuminate\Contracts\Validation\Factory as ValidationFactory;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Branding shared by the Filament panel and the main (Livewire) app: name,
 * primary colour, logo and favicon. Values live in the "branding" settings group.
 *
 * Uploads are checked here as well as in the form: the MIME type is sniffed from
 * the content (not the client's claim), SVG is refused, size is capped, and the
 * file is stored under a random name.
 */
final class Branding
{
    public function __construct(
        private readonly SettingsRepository $settings,
        private readonly Config $config,
        private readonly FilesystemFactory $files,
        private readonly ValidationFactory $validator,
    ) {}

    public function name(): string
    {
        $name = $this->settings->get('branding', 'app_name');

        return is_string($name) && $name !== '' ? $name : (string) $this->config->get('app.name', 'Laravel');
    }

    /** Always a validated #rrggbb value, safe to print into CSS. */
    public function primaryColor(): string
    {
        $color = $this->settings->get('branding', 'primary_color');

        return is_string($color) && preg_match('/^#[0-9a-fA-F]{6}$/', $color) === 1 ? strtolower($color) : '#4f46e5';
    }

    public function logoUrl(): ?string
    {
        return $this->url('logo_path');
    }

    public function faviconUrl(): ?string
    {
        return $this->url('favicon_path');
    }

    /**
     * @return array{name: string, primary_color: string, logo_url: string|null, favicon_url: string|null}
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name(),
            'primary_color' => $this->primaryColor(),
            'logo_url' => $this->logoUrl(),
            'favicon_url' => $this->faviconUrl(),
        ];
    }

    /**
     * @throws ValidationException
     */
    public function storeUpload(AccessSubject $admin, string $reason, string $kind, UploadedFile $file): string
    {
        $this->validateUpload($kind, $file);
        $disk = $this->disk();
        $extension = match ($this->sniff($file)) {
            'image/png' => 'png',
            'image/jpeg' => 'jpg',
            'image/webp' => 'webp',
            default => 'ico',
        };
        $path = $file->storeAs($this->directory(), $kind.'-'.Str::random(32).'.'.$extension, ['disk' => $disk]);
        if ($path === false) {
            throw ValidationException::withMessages([$kind => 'The file could not be stored.']);
        }
        $this->setPath($admin, $reason, $kind, $path);

        return $path;
    }

    /**
     * Point the logo/favicon at an already-stored file (the Filament upload field
     * stores first); the file is re-validated from disk.
     *
     * @throws ValidationException
     */
    public function useStoredFile(AccessSubject $admin, string $reason, string $kind, string $path): void
    {
        $disk = $this->files->disk($this->disk());
        if (! str_starts_with($path, $this->directory().'/') || str_contains($path, '..') || ! $disk->exists($path)) {
            throw ValidationException::withMessages([$kind => 'Unknown file.']);
        }
        $absolute = $disk->path($path);
        $this->validateUpload($kind, new UploadedFile($absolute, basename($absolute), null, null, true));
        $this->setPath($admin, $reason, $kind, $path);
    }

    /**
     * @throws ValidationException
     */
    public function validateUpload(string $kind, UploadedFile $file): void
    {
        [$mimes, $maxKb] = match ($kind) {
            'logo' => [(array) $this->config->get('admin-panel.branding.logo_mimes'), (int) $this->config->get('admin-panel.branding.logo_max_kb', 512)],
            'favicon' => [(array) $this->config->get('admin-panel.branding.favicon_mimes'), (int) $this->config->get('admin-panel.branding.favicon_max_kb', 64)],
            default => throw ValidationException::withMessages(['kind' => 'Unknown upload.']),
        };
        $this->validator->make([$kind => $file], [$kind => ['required', 'file', 'max:'.$maxKb]])->validate();
        // Decide by the bytes, never by the name or the client's Content-Type. SVG is never allowed.
        $sniffed = $this->sniff($file);
        if (! in_array($sniffed, $mimes, true)) {
            throw ValidationException::withMessages([$kind => 'Upload a '.implode(', ', $mimes).' file.']);
        }
        if (in_array($sniffed, ['image/png', 'image/jpeg', 'image/webp'], true) && @getimagesize((string) $file->getRealPath()) === false) {
            throw ValidationException::withMessages([$kind => 'The image could not be read.']);
        }
    }

    private function sniff(UploadedFile $file): string
    {
        $path = $file->getRealPath();
        $type = $path === false ? false : (new \finfo(FILEINFO_MIME_TYPE))->file($path);

        return is_string($type) ? $type : 'application/octet-stream';
    }

    public function disk(): string
    {
        return (string) $this->config->get('admin-panel.branding.disk', 'public');
    }

    public function directory(): string
    {
        return trim((string) $this->config->get('admin-panel.branding.directory', 'branding'), '/');
    }

    private function setPath(AccessSubject $admin, string $reason, string $kind, string $path): void
    {
        $this->settings->save($admin, $reason, 'branding', [$kind === 'logo' ? 'logo_path' : 'favicon_path' => $path]);
    }

    private function url(string $key): ?string
    {
        $path = $this->settings->get('branding', $key);
        if (! is_string($path) || $path === '') {
            return null;
        }

        /** @var FilesystemAdapter $disk */
        $disk = $this->files->disk($this->disk());

        return $disk->url($path);
    }
}
