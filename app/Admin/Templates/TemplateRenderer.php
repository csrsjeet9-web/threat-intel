<?php

declare(strict_types=1);

namespace App\Admin\Templates;

use App\Admin\Models\NotificationTemplate;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

/**
 * Renders admin-editable templates without ever evaluating them as code.
 *
 *   {{ name }}   a placeholder declared in config('admin-panel.templates.<key>.placeholders')
 *
 * HTML: the Markdown body is rendered with raw HTML stripped and unsafe links
 * dropped, with placeholders swapped for random tokens first; afterwards each
 * token becomes the HTML-escaped value. A token that is a whole href/src only
 * accepts http(s)/mailto URLs ("#" otherwise); inside a longer URL the value is
 * percent-encoded, so a value can never inject markup, attributes or a scheme.
 * Subject and text versions get the plain value with control characters removed.
 */
final readonly class TemplateRenderer
{
    public const string PLACEHOLDER = '/\{\{\s*([a-z][a-z0-9_]{0,63})\s*\}\}/';

    public const int MAX_BODY = 20000;

    public function __construct(private Config $config) {}

    /**
     * @return array<string, array<string, mixed>>
     */
    public function definitions(): array
    {
        /** @var array<string, array<string, mixed>> $definitions */
        $definitions = (array) $this->config->get('admin-panel.templates', []);

        return $definitions;
    }

    /**
     * @return array<string, mixed>
     */
    public function definition(string $key): array
    {
        return $this->definitions()[$key] ?? throw new InvalidArgumentException("Unknown template '{$key}'.");
    }

    /**
     * @return array<string, string> placeholder => text|url
     */
    public function placeholders(string $key): array
    {
        /** @var array<string, string> $placeholders */
        $placeholders = (array) ($this->definition($key)['placeholders'] ?? []);

        return $placeholders;
    }

    /**
     * @return list<string>
     */
    public function validate(string $key, string $subject, string $body): array
    {
        try {
            $allowed = $this->placeholders($key);
        } catch (InvalidArgumentException $e) {
            return [$e->getMessage()];
        }
        $errors = [];
        if (mb_strlen($body) > self::MAX_BODY) {
            $errors[] = 'The body is too long.';
        }
        if (preg_match('/[\r\n]/', $subject) === 1) {
            $errors[] = 'The subject must be one line.';
        }
        // Anything that looks like template syntax but is not a known placeholder.
        preg_match_all('/\{\{(.*?)\}\}|\{!!|<\?/s', $subject."\n".$body, $all);
        foreach ($all[0] as $i => $match) {
            $name = trim($all[1][$i] ?? '');
            if (preg_match(self::PLACEHOLDER, $match) !== 1 || ! array_key_exists($name, $allowed)) {
                $errors[] = "Unknown or invalid placeholder: {$match}. Allowed: ".implode(', ', array_map(fn (string $p): string => '{{ '.$p.' }}', array_keys($allowed)));
            }
        }

        return array_values(array_unique($errors));
    }

    /**
     * Render the stored template (or the config default when none is stored or it is disabled).
     *
     * @param  array<string, mixed>  $data
     */
    public function render(string $key, array $data): RenderedTemplate
    {
        $definition = $this->definition($key);
        $template = null;
        try {
            $template = NotificationTemplate::query()->where('key', $key)->where('enabled', true)->first();
        } catch (Throwable) {
            // table missing: fall back to the default
        }

        return $this->renderString(
            $key,
            $template->subject ?? (string) ($definition['subject'] ?? ''),
            $template->body ?? (string) ($definition['body'] ?? ''),
            $data,
        );
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function renderString(string $key, string $subject, string $body, array $data): RenderedTemplate
    {
        $types = $this->placeholders($key);
        $values = [];
        foreach ($types as $name => $type) {
            $value = $data[$name] ?? '';
            $values[$name] = is_scalar($value) || $value instanceof \Stringable ? (string) $value : '';
        }

        return new RenderedTemplate(
            subject: $this->plain($subject, $values, oneLine: true),
            html: $this->html($body, $values, $types),
            text: $this->plain($body, $values, oneLine: false),
        );
    }

    /**
     * @param  array<string, string>  $values
     */
    private function plain(string $text, array $values, bool $oneLine): string
    {
        $result = (string) preg_replace_callback(self::PLACEHOLDER, function (array $m) use ($values, $oneLine): string {
            $value = $values[$m[1]] ?? '';

            return $oneLine ? (string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $value) : (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value);
        }, $text);

        return $oneLine ? trim($result) : $result;
    }

    /**
     * @param  array<string, string>  $values
     * @param  array<string, string>  $types
     */
    private function html(string $body, array $values, array $types): string
    {
        $nonce = 'ph'.Str::lower(Str::random(10));
        $tokens = [];
        $markdown = (string) preg_replace_callback(self::PLACEHOLDER, function (array $m) use ($nonce, &$tokens): string {
            $token = $nonce.'x'.count($tokens).'x';
            $tokens[$token] = $m[1];

            return $token;
        }, $body);

        $html = Str::markdown($markdown, ['html_input' => 'strip', 'allow_unsafe_links' => false]);

        // Tokens inside URL attributes.
        $html = (string) preg_replace_callback('/(\s(?:href|src)=")([^"]*)(")/', function (array $m) use ($tokens, $values): string {
            $attr = $m[2];
            if (isset($tokens[$attr])) {
                return $m[1].e($this->safeUrl($values[$tokens[$attr]] ?? '')).$m[3];
            }
            foreach ($tokens as $token => $name) {
                $attr = str_replace($token, rawurlencode($values[$name] ?? ''), $attr);
            }

            return $m[1].$attr.$m[3];
        }, $html);

        // Everywhere else: escaped text.
        foreach ($tokens as $token => $name) {
            $value = $values[$name] ?? '';
            if (($types[$name] ?? 'text') === 'url') {
                $value = $this->safeUrl($value);
            }
            $html = str_replace($token, e($value), $html);
        }

        return $html;
    }

    private function safeUrl(string $url): string
    {
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));

        return in_array($scheme, ['http', 'https', 'mailto'], true) && filter_var($url, FILTER_VALIDATE_URL) !== false ? $url : '#';
    }
}
