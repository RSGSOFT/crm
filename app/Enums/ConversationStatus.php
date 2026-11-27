<?php

declare(strict_types=1);

namespace App\Enums;

enum ConversationStatus: string
{
    case Bot = 'bot';
    case Human = 'human';
    case Closed = 'closed';
}
