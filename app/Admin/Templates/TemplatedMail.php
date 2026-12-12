<?php

declare(strict_types=1);

namespace App\Admin\Templates;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/**
 * A mail built from a rendered template (HTML + plain text).
 *
 *   Mail::to($user)->send(TemplatedMail::fromKey('user.invitation', [...]));
 */
class TemplatedMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public RenderedTemplate $rendered) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromKey(string $key, array $data): self
    {
        return new self(app(TemplateRenderer::class)->render($key, $data));
    }

    public function build(): static
    {
        return $this->subject($this->rendered->subject)
            ->html($this->rendered->html)
            ->text('admin-panel.mail.plain', ['text' => $this->rendered->text]);
    }
}
