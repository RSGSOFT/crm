<?php

declare(strict_types=1);

namespace App\Speech;

use App\Speech\Exceptions\SpeechException;

/**
 * Turns a recording (a voice message, a video, an audio file) into text.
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
     * @param  string  $fileName  name of the file as the service should see it; a video is sent as a video
     * @param  string  $mime  media type of the recording
     *
     * @throws SpeechException
     */
    public function transcribe(string $audio, string $language, int $timeoutSeconds, ?string $idempotencyKey = null, string $fileName = 'voice.ogg', string $mime = 'audio/ogg'): Transcript;
}
