<?php

declare(strict_types=1);

namespace App\Knowledge;

/**
 * Makes text comparable across the ways people here really type:
 * Uzbek in Latin or Cyrillic, Russian, and half a dozen apostrophe signs.
 */
final class TextNormalizer
{
    /** Every sign people use for the Uzbek o‘ / g‘ apostrophe and the tutuq belgisi. */
    private const array APOSTROPHES = ['‘', '’', 'ʻ', 'ʼ', '`', '´', 'ʹ', '′', "'"];

    private const array CYRILLIC_TO_LATIN = [
        'а' => 'a', 'б' => 'b', 'в' => 'v', 'г' => 'g', 'д' => 'd', 'е' => 'e', 'ё' => 'yo', 'ж' => 'j',
        'з' => 'z', 'и' => 'i', 'й' => 'y', 'к' => 'k', 'л' => 'l', 'м' => 'm', 'н' => 'n', 'о' => 'o',
        'п' => 'p', 'р' => 'r', 'с' => 's', 'т' => 't', 'у' => 'u', 'ф' => 'f', 'х' => 'x', 'ц' => 'ts',
        'ч' => 'ch', 'ш' => 'sh', 'щ' => 'sh', 'ъ' => '', 'ы' => 'i', 'ь' => '', 'э' => 'e', 'ю' => 'yu',
        'я' => 'ya', 'ў' => 'o', 'қ' => 'q', 'ғ' => 'g', 'ҳ' => 'h',
    ];

    /**
     * Text as it is stored and shown: one apostrophe sign, tidy whitespace.
     */
    public function clean(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = str_replace(self::APOSTROPHES, "'", $text);
        $text = (string) preg_replace('/[^\S\n]+/u', ' ', $text);
        $text = (string) preg_replace('/ ?\n ?/u', "\n", $text);
        $text = (string) preg_replace('/\n{3,}/u', "\n\n", $text);

        return trim($text);
    }

    /**
     * Checksum of a document as it would be published: title and cleaned text.
     */
    public function checksum(string $title, string $content): string
    {
        return hash('sha256', trim($title)."\n".$this->clean($content));
    }

    /**
     * Text as it is searched: lower case, Latin script, no apostrophes, no punctuation.
     * "Ўзбекистон", "O‘zbekiston" and "o'zbekiston" all become "ozbekiston".
     */
    public function searchForm(string $text): string
    {
        $text = mb_strtolower($text);
        $text = str_replace(self::APOSTROPHES, '', $text);
        $text = strtr($text, self::CYRILLIC_TO_LATIN);
        $text = (string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', $text);

        return trim($text);
    }

    /**
     * Distinct search words of a query, longest first.
     *
     * @return list<string>
     */
    public function terms(string $query, int $limit = 8): array
    {
        $terms = array_values(array_unique(array_filter(
            explode(' ', $this->searchForm($query)),
            static fn (string $term): bool => mb_strlen($term) >= 2,
        )));

        usort($terms, static fn (string $a, string $b): int => mb_strlen($b) <=> mb_strlen($a));

        return array_slice($terms, 0, $limit);
    }
}
