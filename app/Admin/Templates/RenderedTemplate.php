<?php

declare(strict_types=1);

namespace App\Admin\Templates;

final readonly class RenderedTemplate
{
    public function __construct(
        public string $subject,
        public string $html,
        public string $text,
    ) {}
}
