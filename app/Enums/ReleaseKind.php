<?php

declare(strict_types=1);

namespace App\Enums;

enum ReleaseKind: string
{
    case Publish = 'publish';
    case Rollback = 'rollback';
}
