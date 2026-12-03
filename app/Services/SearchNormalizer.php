<?php

namespace App\Services;

use Illuminate\Support\Str;

class SearchNormalizer
{
    /**
     * Normalize a raw user search string for MySQL BOOLEAN FULLTEXT.
     * Prepends + to terms by default (AND behavior).
     *
     * Examples:
     *  "brick 1x2" -> "+brick +1x2"
     *  "type 1 -obsolete" -> "+type +1 -obsolete"
     *  '"Charles The Great"' -> '+"charles the great"'
     *  'brick 2 x 2 x 1.667' -> '+brick +"2x2 x1p667"'
     *  'brick -"2 x 2"' -> '+brick -"2x2"'
     */
    public static function booleanMode(string $input): string
    {
        // Before splitting into terms so that unquoted dimensions stay together
        $input = self::joinDimensions(trim($input));

        if (empty($input)) {
            return '';
        }

        $tokens = [];
        $pattern = '/
            (\([^(]+\)|[+-]?"[^"]+"|\S+)   # match quoted phrases OR non-space sequences
        /x';

        preg_match_all($pattern, $input, $matches);

        foreach ($matches[0] as $token) {
            preg_match('/^([+-]?)(.*)$/s', trim($token), $parts);
            $sign = $parts[1] === '-' ? '-' : '+'; // default AND

            $term = self::normalizeToken($parts[2]);

            // Skip terms too short for the index
            if (mb_strlen(trim($term, '" ')) < 2) {
                continue;
            }

            $tokens[] = $sign . $term;
        }
        return implode(' ', $tokens);
    }

    /**
     * Prepare text for the fulltext index so that it matches normalized searches.
     *
     * Examples:
     *  "Brick  2 x  2 x  1" -> "Brick 2x2 x1"
     *  "Cocoon  4 x  4 x  1.667" -> "Cocoon 4x4 x1p667"
     *  "Set 375-2" -> "Set 375d2"
     */
    public static function indexText(?string $text): string
    {
        return Str::squish(self::normalizeText($text ?? ''));
    }

    /**
     * Normalize dimensions, decimal numbers and hyphenated words.
     *
     * Only the first two dimensions are one word: the index matches parts of words, so a
     * search for 2x2 would otherwise match 1x2x2.
     */
    protected static function normalizeText(string $text): string
    {
        // The index splits words on a period or hyphen: 3.18 -> 3p18, 375-2 -> 375d2
        $text = preg_replace(
            ['/(?<=\d)\.(?=\d)/', '/(?<=\w)-(?=\w)/'],
            ['p', 'd'],
            self::joinDimensions($text)
        );

        return preg_replace_callback(
            '/(\d[\dp]*x\d[\dp]*)((?:x\d[\dp]*)+)/i',
            fn (array $matches): string => $matches[1] . str_ireplace('x', ' x', $matches[2]),
            $text
        );
    }

    /**
     * Remove the spaces in dimensions: 2 x 2 x 1 -> 2x2x1
     */
    protected static function joinDimensions(string $text): string
    {
        return preg_replace('/(?<=\d)\s*x\s*(?=\d)/i', 'x', $text);
    }

    /**
     * Normalize individual token
     * Example transformations:
     *  - lowercase everything
     *  - collapse internal spaces
     *  - normalize dimensions (optional)
     */
    protected static function normalizeToken(string $token): string
    {
        // Remove outer quotes but preserve phrase
        $isPhrase = false;
        if (str_starts_with($token, '"') && str_ends_with($token, '"')) {
            $isPhrase = true;
            $token = substr($token, 1, -1);
        }

        $token = trim($token);

        // A trailing hyphen would be a boolean operator
        $token = rtrim($token, '-');

        // Example: collapse multiple spaces
        $token = preg_replace('/\s+/', ' ', $token);

        $isWord = !str_contains($token, ' ');
        $token = self::normalizeText($token);

        // Lowercase for consistency
        $token = mb_strtolower($token);

        // A word with three or more dimensions is now several words
        if ($isPhrase || ($isWord && str_contains($token, ' '))) {
            $token = '"' . $token . '"';
        }

        return $token;
    }

    /**
     * Fallback for LIKE queries
     */
    public static function like(string $input): string
    {
        $token = self::normalizeToken($input);
        return '%' . $token . '%';
    }
}
