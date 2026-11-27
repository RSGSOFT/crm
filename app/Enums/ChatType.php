<?php

declare(strict_types=1);

namespace App\Enums;

enum ChatType: string
{
    case Private = 'private';
    case Group = 'group';

    public static function fromTelegram(string $type): self
    {
        return $type === 'private' ? self::Private : self::Group;
    }
}
