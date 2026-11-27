<?php

declare(strict_types=1);

namespace App\Support\Platform;

enum CheckStatus: string
{
    case Ok = 'OK';
    case Warn = 'WARN';
    case Fail = 'FAIL';
    case Manual = 'MANUAL';
}
