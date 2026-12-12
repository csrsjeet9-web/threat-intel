<?php

declare(strict_types=1);

namespace App\Admin\Settings;

use App\Admin\Audit\AdminAudit;
use App\Admin\Authorization\AdminGate;
use App\Admin\Models\AppSetting;
use App\Authorization\Contracts\AccessSubject;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Contracts\Validation\Factory as ValidationFactory;
use InvalidArgumentException;
use Throwable;

/**
 * Typed, DB-backed settings defined in config('admin-panel.settings.groups').
 *
 * - Values are JSON in app_settings; secrets are encrypted with APP_KEY and the
 *   cache only ever holds the ciphertext.
 * - The whole table is cached under one key and the key is forgotten on every
 *   write (plus an in-memory copy for the request).
 * - formState() never contains a secret: secret fields are write-only.
 * - Every save needs the group's permission (AdminGate), is validated against the
 *   field types and audited (secrets redacted).
 *
 *   app(SettingsRepository::class)->get('security', 'password_min_length');   // 12
 */
final class SettingsRepository
{
    /** @var array<string, array{value: string|null, secret: bool}>|null */
    private ?array $rows = null;

    public function __construct(
        private readonly Config $config,
        private readonly CacheFactory $cache,
        private readonly Encrypter $encrypter,
        private readonly ValidationFactory $validator,
        private readonly AdminAudit $audit,
        private readonly AdminGate $gate,
    ) {}

    /**
     * @return array<string, array{label: string, permission: string, hidden: bool, fields: array<string, array<string, mixed>>}>
     */
    public function groups(): array
    {
        $groups = [];
        foreach ((array) $this->config->get('admin-panel.settings.groups', []) as $name => $group) {
            $group = (array) $group;
            /** @var array<string, array<string, mixed>> $fields */
            $fields = (array) ($group['fields'] ?? []);
            $groups[(string) $name] = [
                'label' => (string) ($group['label'] ?? $name),
                'permission' => (string) ($group['permission'] ?? "settings.{$name}.manage"),
                'hidden' => (bool) ($group['hidden'] ?? false),
                'fields' => $fields,
            ];
        }

        return $groups;
    }

    /**
     * @return array<string, mixed>
     */
    public function field(string $group, string $key): array
    {
        $field = $this->groups()[$group]['fields'][$key] ?? null;
        if ($field === null) {
            throw new InvalidArgumentException("Unknown setting {$group}.{$key}.");
        }

        return $field;
    }

    public function get(string $group, string $key): mixed
    {
        $field = $this->field($group, $key);
        $row = $this->rows()["{$group}.{$key}"] ?? null;
        if ($row === null || $row['value'] === null) {
            return $field['default'] ?? null;
        }
        if (($field['type'] ?? 'string') === 'secret') {
            try {
                return $this->encrypter->decryptString($row['value']);
            } catch (Throwable) {
                return null;   // APP_KEY rotated without re-encrypting: treat as unset
            }
        }

        return $this->cast($field, json_decode($row['value'], true));
    }

    /**
     * All values of a group for application code (secrets decrypted).
     *
     * @return array<string, mixed>
     */
    public function group(string $group): array
    {
        $values = [];
        foreach (array_keys($this->groups()[$group]['fields'] ?? []) as $key) {
            $values[$key] = $this->get($group, $key);
        }

        return $values;
    }

    /**
     * Values for a form: secrets are always null (write-only).
     *
     * @return array<string, mixed>
     */
    public function formState(string $group): array
    {
        $values = [];
        foreach ($this->groups()[$group]['fields'] ?? [] as $key => $field) {
            $values[$key] = ($field['type'] ?? 'string') === 'secret' ? null : $this->get($group, $key);
        }

        return $values;
    }

    public function hasSecret(string $group, string $key): bool
    {
        return ($this->rows()["{$group}.{$key}"]['value'] ?? null) !== null;
    }

    /**
     * Validation rules per field, derived from the field type.
     *
     * @return array<string, list<mixed>>
     */
    public function rules(string $group): array
    {
        $rules = [];
        foreach ($this->groups()[$group]['fields'] ?? [] as $key => $field) {
            $rules[$key] = self::rulesFor($field);
        }

        return $rules;
    }

    /**
     * @param  array<string, mixed>  $field
     * @return list<mixed>
     */
    public static function rulesFor(array $field): array
    {
        $max = isset($field['max']) && is_numeric($field['max']) ? (int) $field['max'] : null;

        return match ($field['type'] ?? 'string') {
            'int' => array_values(array_filter(['required', 'integer',
                isset($field['min']) ? 'min:'.(int) $field['min'] : null,
                $max !== null ? 'max:'.$max : null])),
            'bool' => ['boolean'],
            'email' => ['nullable', 'email:rfc', 'max:255'],
            'url' => ['nullable', 'url:http,https', 'max:2048'],
            'color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'select' => ['nullable', 'in:'.implode(',', array_keys((array) ($field['options'] ?? [])))],
            'secret' => ['nullable', 'string', 'max:4096'],
            'text' => ['nullable', 'string', 'max:'.($max ?? 5000)],
            default => ['nullable', 'string', 'max:'.($max ?? 255)],
        };
    }

    /**
     * Validate and store a group. Secret fields left empty keep their stored value;
     * list them in $clearSecrets to remove them.
     *
     * @param  array<string, mixed>  $values
     * @param  list<string>  $clearSecrets
     */
    public function save(AccessSubject $admin, string $reason, string $group, array $values, array $clearSecrets = []): void
    {
        $definition = $this->groups()[$group] ?? throw new InvalidArgumentException("Unknown settings group {$group}.");
        $this->gate->authorize($admin, $definition['permission']);
        $fields = $definition['fields'];
        $values = array_intersect_key($values, $fields);
        $this->validator->make($values, array_intersect_key($this->rules($group), $values))->validate();

        $secretKeys = array_keys(array_filter($fields, fn (array $f): bool => ($f['type'] ?? null) === 'secret'));
        $before = [];
        $after = [];
        $writes = [];
        foreach ($fields as $key => $field) {
            $isSecret = in_array($key, $secretKeys, true);
            if ($isSecret) {
                $clear = in_array($key, $clearSecrets, true);
                $new = $values[$key] ?? null;
                if (! $clear && ($new === null || $new === '')) {
                    continue;   // write-only: empty means "unchanged"
                }
                $before[$key] = $this->hasSecret($group, $key) ? '[set]' : null;
                $after[$key] = $clear ? null : '[changed]';
                $writes[$key] = ['value' => $clear ? null : $this->encrypter->encryptString((string) $new), 'secret' => true];

                continue;
            }
            if (! array_key_exists($key, $values)) {
                continue;
            }
            $new = $this->cast($field, $values[$key]);
            $old = $this->get($group, $key);
            if ($new === $old) {
                continue;
            }
            $before[$key] = $old;
            $after[$key] = $new;
            $writes[$key] = ['value' => json_encode($new, JSON_THROW_ON_ERROR), 'secret' => false];
        }
        if ($writes === []) {
            return;
        }

        $this->audit->write($admin, $reason, 'settings.updated', 'app_settings', $group, $before, $after, function () use ($admin, $group, $writes): void {
            foreach ($writes as $key => $write) {
                AppSetting::query()->updateOrCreate(
                    ['group' => $group, 'key' => $key],
                    ['value' => $write['value'], 'is_secret' => $write['secret'], 'updated_by' => $admin->accessSubjectId()],
                );
            }
        });
        $this->flush();
    }

    public function flush(): void
    {
        $this->rows = null;
        $this->cache->store()->forget($this->cacheKey());
    }

    /**
     * @param  array<string, mixed>  $field
     */
    private function cast(array $field, mixed $value): mixed
    {
        if ($value === null || $value === '') {
            return match ($field['type'] ?? 'string') {
                'bool' => false,
                'int' => $field['default'] ?? 0,
                default => null,
            };
        }

        return match ($field['type'] ?? 'string') {
            'int' => is_numeric($value) ? (int) $value : ($field['default'] ?? 0),
            'bool' => filter_var($value, FILTER_VALIDATE_BOOL),
            default => is_scalar($value) ? (string) $value : null,
        };
    }

    /**
     * @return array<string, array{value: string|null, secret: bool}>
     */
    private function rows(): array
    {
        if ($this->rows !== null) {
            return $this->rows;
        }
        try {
            /** @var array<string, array{value: string|null, secret: bool}> $rows */
            $rows = $this->cache->store()->rememberForever($this->cacheKey(), fn (): array => AppSetting::query()
                ->get(['group', 'key', 'value', 'is_secret'])
                ->mapWithKeys(fn (AppSetting $s): array => ["{$s->group}.{$s->key}" => ['value' => $s->value, 'secret' => $s->is_secret]])
                ->all());
        } catch (Throwable) {
            return [];   // table not migrated yet (fresh install, early boot): defaults apply
        }

        return $this->rows = $rows;
    }

    private function cacheKey(): string
    {
        return (string) $this->config->get('admin-panel.settings.cache_key', 'admin-panel:settings');
    }
}
