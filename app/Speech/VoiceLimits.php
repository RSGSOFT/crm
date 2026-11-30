<?php

declare(strict_types=1);

namespace App\Speech;

use App\Models\Workspace;

/**
 * The shortest and the longest recording that is turned into text, in seconds,
 * separately for voice (and audio) and for video. An admin sets them in Settings;
 * until then the values of config/bots.php are used.
 */
final class VoiceLimits
{
    public const string VOICE = 'voice';

    public const string VIDEO = 'video';

    /**
     * @param  array<string, mixed>  $block
     */
    public static function kindOf(array $block): string
    {
        return str_starts_with((string) ($block['mime'] ?? ''), 'video/') ? self::VIDEO : self::VOICE;
    }

    /**
     * @return array{voice: array{min: int, max: int}, video: array{min: int, max: int}}
     */
    public static function of(int $workspaceId): array
    {
        $saved = Workspace::query()->whereKey($workspaceId)->value('settings');
        $saved = is_string($saved) ? json_decode($saved, true) : $saved;
        $limits = [];

        foreach ([self::VOICE, self::VIDEO] as $kind) {
            $min = $saved['recordings'][$kind]['min'] ?? null;
            $max = $saved['recordings'][$kind]['max'] ?? null;

            $limits[$kind] = [
                'min' => is_numeric($min) ? max(0, (int) $min) : (int) config('bots.voice.min_seconds'),
                'max' => is_numeric($max) ? min(self::ceiling(), max(1, (int) $max)) : (int) config('bots.voice.max_seconds'),
            ];
        }

        return $limits;
    }

    /**
     * Why this recording is not sent for transcription, or null when its length is fine.
     * A recording whose length Telegram did not tell is never called too short.
     *
     * @param  array<string, mixed>  $block
     */
    public static function refusal(int $workspaceId, array $block): ?string
    {
        $limit = self::of($workspaceId)[self::kindOf($block)];
        $seconds = (int) ($block['duration'] ?? 0);

        return match (true) {
            $seconds > $limit['max'] => 'too long',
            $seconds > 0 && $seconds < $limit['min'] => 'too short',
            default => null,
        };
    }

    /**
     * @param  array{voice: array{min: int, max: int}, video: array{min: int, max: int}}  $limits
     */
    public static function save(int $workspaceId, array $limits): void
    {
        $workspace = Workspace::query()->findOrFail($workspaceId);
        $settings = $workspace->settings ?? [];
        $settings['recordings'] = $limits;

        $workspace->update(['settings' => $settings]);
    }

    /**
     * The longest recording the panel lets an admin allow.
     */
    public static function ceiling(): int
    {
        return (int) config('bots.voice.ceiling_seconds');
    }
}
