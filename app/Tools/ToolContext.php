<?php

declare(strict_types=1);

namespace App\Tools;

use App\Enums\BotVariant;
use App\Models\Bot;
use App\Models\Contact;
use App\Models\Conversation;

final readonly class ToolContext
{
    /**
     * @param  bool  $sandbox  test or eval conversation: tools with side effects are not really run
     * @param  BotVariant  $variant  which knowledge a search reads: the live one, or the draft in a test or a check
     */
    public function __construct(
        public Bot $bot,
        public Conversation $conversation,
        public ?Contact $contact,
        public bool $sandbox = false,
        public BotVariant $variant = BotVariant::Live,
    ) {}
}
