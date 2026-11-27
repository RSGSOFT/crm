<?php

declare(strict_types=1);

namespace App\Knowledge;

/**
 * Cuts a document into passages small enough to hand to the model.
 * Paragraphs are kept whole when they fit; each passage repeats the tail of
 * the previous one so a fact split across a border is still found.
 */
final class Chunker
{
    /**
     * @return list<string>
     */
    public function split(string $text, ?int $size = null, ?int $overlap = null): array
    {
        $size = max(200, $size ?? (int) config('bots.knowledge.chunk_size'));
        $overlap = max(0, min($overlap ?? (int) config('bots.knowledge.chunk_overlap'), intdiv($size, 2)));

        $chunks = [];
        $current = '';

        foreach ($this->pieces($text, $size) as $piece) {
            if ($current !== '' && mb_strlen($current) + mb_strlen($piece) + 2 > $size) {
                $chunks[] = $current;
                $current = $this->tail($current, $overlap);
            }

            $current = $current === '' ? $piece : $current."\n\n".$piece;
        }

        if (trim($current) !== '') {
            $chunks[] = $current;
        }

        return $chunks;
    }

    /**
     * Paragraphs, with any paragraph longer than a chunk cut at word borders.
     *
     * @return list<string>
     */
    private function pieces(string $text, int $size): array
    {
        $pieces = [];

        foreach (preg_split('/\n\s*\n/u', $text) ?: [] as $paragraph) {
            $paragraph = trim($paragraph);

            while (mb_strlen($paragraph) > $size) {
                $cut = mb_strrpos(mb_substr($paragraph, 0, $size), ' ');
                $cut = $cut === false || $cut < intdiv($size, 2) ? $size : $cut;
                $pieces[] = trim(mb_substr($paragraph, 0, $cut));
                $paragraph = trim(mb_substr($paragraph, $cut));
            }

            if ($paragraph !== '') {
                $pieces[] = $paragraph;
            }
        }

        return $pieces;
    }

    private function tail(string $chunk, int $overlap): string
    {
        if ($overlap === 0 || mb_strlen($chunk) <= $overlap) {
            return '';
        }

        $tail = mb_substr($chunk, -$overlap);
        $space = mb_strpos($tail, ' ');

        return $space === false ? $tail : trim(mb_substr($tail, $space));
    }
}
