<?php

declare(strict_types=1);

namespace App\Tools\Builtin;

use App\Models\Lead;
use App\Tools\BotTool;
use App\Tools\ToolContext;
use App\Tools\ToolResult;

final class CreateLead implements BotTool
{
    private const int MAX_NAME_LENGTH = 120;

    private const int MAX_REQUEST_LENGTH = 1000;

    public function name(): string
    {
        return 'create_lead';
    }

    public function description(): string
    {
        return 'Save a request from the person so that a colleague contacts them: an order, a call-back, a price request, '
            .'a visit. Call it only when the person has clearly asked for this and has given a phone number. '
            .'Never invent a phone number or a name; ask for what is missing first. Call it once per request.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'phone' => [
                    'type' => 'string',
                    'description' => 'Phone number exactly as the person gave it, for example +998901234567.',
                ],
                'name' => [
                    'type' => 'string',
                    'description' => 'Name of the person, if they gave one.',
                ],
                'request' => [
                    'type' => 'string',
                    'description' => 'What the person wants, in one or two sentences, in their language.',
                ],
            ],
            'required' => ['phone', 'request'],
        ];
    }

    public function hasSideEffects(): bool
    {
        return true;
    }

    public function handle(array $input, ToolContext $context): ToolResult
    {
        $phone = $this->phone($input['phone'] ?? null);

        if ($phone === null) {
            return ToolResult::error('The phone number is not valid. Ask the person for their phone number with the country code and call the tool again.');
        }

        $request = is_string($input['request'] ?? null) ? trim($input['request']) : '';

        if ($request === '') {
            return ToolResult::error('Describe in "request" what the person wants.');
        }

        $name = is_string($input['name'] ?? null) ? trim($input['name']) : '';
        $name = $name !== '' ? $name : (string) $context->contact?->displayName();

        $existing = Lead::query()
            ->where('conversation_id', $context->conversation->id)
            // The same number with and without the leading plus is one number.
            ->whereIn('phone', [ltrim($phone, '+'), '+'.ltrim($phone, '+')])
            ->where('created_at', '>=', now()->subMinutes((int) config('bots.tools.lead_dedupe_minutes')))
            ->latest('id')
            ->first();

        if ($existing !== null) {
            return ToolResult::ok("This request is already saved as number {$existing->id}. Do not save it again.", ['lead_id' => $existing->id, 'duplicate' => true]);
        }

        $lead = Lead::create([
            'workspace_id' => $context->bot->workspace_id,
            'bot_id' => $context->bot->id,
            'conversation_id' => $context->conversation->id,
            'contact_id' => $context->contact?->id,
            'name' => mb_substr($name, 0, self::MAX_NAME_LENGTH) ?: null,
            'phone' => $phone,
            'data' => ['request' => mb_substr($request, 0, self::MAX_REQUEST_LENGTH)],
        ]);

        if ($context->contact !== null && blank($context->contact->phone)) {
            $context->contact->update(['phone' => $phone]);
        }

        return ToolResult::ok("Saved as request number {$lead->id}. Tell the person that a colleague will contact them.", ['lead_id' => $lead->id]);
    }

    /**
     * Digits with an optional leading plus, 7 to 15 digits long; anything else is rejected.
     */
    private function phone(mixed $value): ?string
    {
        if (! is_string($value) && ! is_int($value)) {
            return null;
        }

        $value = trim((string) $value);

        if (preg_match('/[^\d\s()+\-.]/', $value) === 1) {
            return null;
        }

        $digits = (string) preg_replace('/\D+/', '', $value);

        if (strlen($digits) < 7 || strlen($digits) > 15) {
            return null;
        }

        return (str_starts_with($value, '+') ? '+' : '').$digits;
    }
}
