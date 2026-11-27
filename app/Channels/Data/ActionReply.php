<?php

declare(strict_types=1);

namespace App\Channels\Data;

/**
 * What the person who pressed a button sees.
 */
final readonly class ActionReply
{
    /**
     * @param  string  $notice  a short pop-up shown only to the person who pressed
     * @param  string|null  $newText  when set, replaces the text of the message and removes its buttons
     */
    public function __construct(
        public string $notice,
        public ?string $newText = null,
    ) {}
}
