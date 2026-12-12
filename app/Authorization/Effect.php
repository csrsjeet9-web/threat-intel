<?php

declare(strict_types=1);

namespace App\Authorization;

enum Effect: string
{
    case Allow = 'allow';
    case Deny = 'deny';
}
