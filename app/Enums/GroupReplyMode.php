<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * When a bot answers in a group chat.
 */
enum GroupReplyMode: string
{
    /** Only when the bot is mentioned or its message is replied to. */
    case MentionOrReply = 'mention_or_reply';

    /** Every message in the group. */
    case Always = 'always';
}
