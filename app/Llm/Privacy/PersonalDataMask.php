<?php

declare(strict_types=1);

namespace App\Llm\Privacy;

/**
 * Hides phone numbers and tax numbers (INN, PINFL) in a text before it leaves for the model,
 * and puts them back in what the model returns.
 *
 * A number becomes a placeholder such as "[phone-kdbanfpc]". The same number always gets the
 * same placeholder, so the model can still tell two numbers apart and pass one to a tool; the
 * tool then receives the real number. Names are not touched: tasks and reports need them.
 *
 * Only clear cases are hidden. A bare nine-digit number is left alone unless a word such as
 * "tel" or "INN" stands before it, because it may just as well be a price.
 */
final class PersonalDataMask
{
    private const string PLACEHOLDER = '/\[(?:phone|inn)-[a-p]{8}\]/';

    /** @var array<string, string> placeholder => the text it stands for, as first seen */
    private array $originals = [];

    public function mask(string $text): string
    {
        if ($text === '' || ! preg_match('/\d{2}/', $text)) {
            return $text;
        }

        // A tax number named as such: 9 digits (INN) or 14 (PINFL).
        $text = $this->replace('/((?:inn|инн|stir|стир|pinfl|пинфл|jshshir|жшшир)[^\d\n\[]{0,12})(\d{14}|\d{9})(?!\d)/iu', $text, 'inn', group: 2);

        // A phone number in international form, with or without the plus for Uzbekistan.
        $text = $this->replace('/(?<![\w\d])\+\d[\d\s\-()]{8,17}\d(?!\d)/u', $text, 'phone');
        $text = $this->replace('/(?<![\w\d+])998[\s\-()]{0,2}\d{2}[\s\-()]{0,2}\d{3}[\s\-]?\d{2}[\s\-]?\d{2}(?!\d)/u', $text, 'phone');

        // A local number written in groups: 90 123 45 67, (90) 123-45-67.
        $text = $this->replace('/(?<![\w\d])\(?\d{2}\)?[\s\-]\d{3}[\s\-]\d{2}[\s\-]\d{2}(?!\d)/u', $text, 'phone');

        // Nine digits in a row after a word that says it is a phone.
        $text = $this->replace('/((?:tel|тел|telefon|телефон|raqam|номер|phone)[^\d\n\[]{0,12})(\d{9})(?!\d)/iu', $text, 'phone', group: 2);

        // A bare 14-digit number is a personal number (PINFL) far more often than anything else.
        return $this->replace('/(?<![\w\d])\d{14}(?!\d)/u', $text, 'inn');
    }

    public function unmask(string $text): string
    {
        if ($this->originals === [] || ! str_contains($text, '[')) {
            return $text;
        }

        return (string) preg_replace_callback(self::PLACEHOLDER, fn (array $match): string => $this->originals[$match[0]] ?? $match[0], $text);
    }

    /**
     * The same for every string inside a structure (the input of a tool call).
     */
    public function unmaskDeep(mixed $value): mixed
    {
        if (is_string($value)) {
            return $this->unmask($value);
        }

        if (is_array($value)) {
            return array_map(fn (mixed $item): mixed => $this->unmaskDeep($item), $value);
        }

        return $value;
    }

    public function maskDeep(mixed $value): mixed
    {
        if (is_string($value)) {
            return $this->mask($value);
        }

        if (is_array($value)) {
            return array_map(fn (mixed $item): mixed => $this->maskDeep($item), $value);
        }

        return $value;
    }

    public function hidSomething(): bool
    {
        return $this->originals !== [];
    }

    private function replace(string $pattern, string $text, string $kind, int $group = 0): string
    {
        return (string) preg_replace_callback($pattern, function (array $match) use ($kind, $group): string {
            $found = $match[$group];
            $placeholder = $this->placeholder($kind, $found);

            $this->originals[$placeholder] ??= $found;

            return $group === 0 ? $placeholder : $match[1].$placeholder;
        }, $text);
    }

    /**
     * Letters only, so a placeholder is never mistaken for a number; the same digits give the same placeholder.
     */
    private function placeholder(string $kind, string $found): string
    {
        $digits = (string) preg_replace('/\D/', '', $found);

        // +998 90 123 45 67 and 90 123 45 67 are one number.
        if ($kind === 'phone' && strlen($digits) === 12 && str_starts_with($digits, '998')) {
            $digits = substr($digits, 3);
        }

        $hash = substr(hash_hmac('sha256', $kind.':'.$digits, (string) config('app.key')), 0, 8);

        return '['.$kind.'-'.strtr($hash, '0123456789abcdef', 'abcdefghijklmnop').']';
    }
}
