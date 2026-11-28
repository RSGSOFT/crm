<?php

declare(strict_types=1);

namespace App\Speech\NeuronAi;

use App\Speech\Exceptions\SpeechException;
use App\Speech\SpeechToText;
use App\Speech\Transcript;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * NeuronAI speech-to-text: POST {base}/stt/transcribe, multipart "file" + "language".
 * Reference: https://docs.neuronai.uz/uz/api/reference/
 */
final class NeuronAiSpeech implements SpeechToText
{
    public function isConfigured(): bool
    {
        return filled(config('bots.voice.neuronai.api_key'));
    }

    public function transcribe(string $audio, string $language, int $timeoutSeconds, ?string $idempotencyKey = null, string $fileName = 'voice.ogg', string $mime = 'audio/ogg'): Transcript
    {
        if (! $this->isConfigured()) {
            throw new SpeechException('NeuronAI key is not set (NEURONAI_API_KEY).');
        }

        $request = Http::withToken((string) config('bots.voice.neuronai.api_key'))
            ->acceptJson()
            ->connectTimeout((int) config('bots.voice.connect_timeout'))
            ->timeout(max(1, $timeoutSeconds))
            ->attach('file', $audio, $fileName, ['Content-Type' => $mime]);

        if ($idempotencyKey !== null && $idempotencyKey !== '') {
            $request = $request->withHeaders(['Idempotency-Key' => mb_substr($idempotencyKey, 0, 191)]);
        }

        try {
            $response = $request->post(
                rtrim((string) config('bots.voice.neuronai.base_url'), '/').'/stt/transcribe',
                ['language' => $language],
            );
        } catch (ConnectionException $exception) {
            throw new SpeechException('NeuronAI did not answer: '.$exception->getMessage());
        }

        if (! $response->successful()) {
            throw new SpeechException(sprintf(
                'NeuronAI transcription failed: HTTP %d %s',
                $response->status(),
                (string) $response->json('error.code', ''),
            ));
        }

        $seconds = $response->json('data.duration_seconds');
        $detected = $response->json('data.language');

        return new Transcript(
            text: trim((string) $response->json('data.text', '')),
            language: is_string($detected) ? $detected : null,
            seconds: is_numeric($seconds) ? (float) $seconds : null,
        );
    }
}
