<?php

declare(strict_types=1);

namespace App\Speech;

use App\Speech\Exceptions\SpeechException;

/**
 * Turns a recorded voice message into text.
 */
interface SpeechToText
{
    /**
     * False when the service has no credentials; nothing is sent then.
     */
    public function isConfigured(): bool;

    /**
     * @param  string  $audio  raw bytes of the recording
     * @param  string  $language  a language code, or "auto"
     * @param  string|null  $idempotencyKey  the same key for the same recording makes a retry free of a second charge
     *
     * @throws SpeechException
     */
    public function transcribe(string $audio, string $language, int $timeoutSeconds, ?string $idempotencyKey = null): Transcript;
}
