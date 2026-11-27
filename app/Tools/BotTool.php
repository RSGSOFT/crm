<?php

declare(strict_types=1);

namespace App\Tools;

/**
 * One action a bot may take. Business specifics live in implementations of
 * this interface, never in the core.
 */
interface BotTool
{
    public function name(): string;

    public function description(): string;

    /**
     * JSON schema of the input object.
     *
     * @return array<string, mixed>
     */
    public function schema(): array;

    /**
     * True when the tool changes something outside the conversation: saves a
     * record, messages another chat, sends a file. Such tools are not really
     * run in test and eval conversations.
     */
    public function hasSideEffects(): bool;

    /**
     * The model's input is untrusted: validate it here before acting on it.
     * The bot, workspace and conversation come from the context, never from the input.
     *
     * @param  array<string, mixed>  $input
     */
    public function handle(array $input, ToolContext $context): ToolResult;
}
