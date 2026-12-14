<?php

namespace App\Services;

use Illuminate\Support\Str;

class SearchNormalizer
{
    /**
     * The shortest word the fulltext index holds (the server's innodb_ft_min_token_size).
     */
    public const MIN_WORD_LENGTH = 3;

    /**
     * Normalize a raw user search string for MySQL BOOLEAN FULLTEXT.
     * Prepends + to terms by default (AND behavior) and matches words by their start.
     *
     * Examples:
     *  "brick 1x2" -> "+brick* +1x2*"
     *  "type 1 -obsolete" -> "+type* -obsolete*"
     *  '"Charles The Great"' -> '+"charles the great"'
     *  'brick 2 x 2 x 1.667' -> '+brick* +2x2x1p667*'
     *  'brick -"2 x 2"' -> '+brick* -"2x2"'
     */
    public static function booleanMode(string $input): string
    {
        return collect(self::terms($input))
            ->map(fn (array $term): string => $term['sign']
                . ($term['kind'] === 'phrase' ? "\"{$term['text']}\"" : $term['text'])
                . ($term['kind'] === 'word' ? '*' : ''))
            ->implode(' ');
    }

    /**
     * The words and phrases a search requires, normalized like the index text, e.g. 'Brick 2 x 2 -round' -> ['brick', '2x2'].
     *
     * @return list<string>
     */
    public static function requiredText(string $input): array
    {
        return collect(self::terms($input))
            ->filter(fn (array $term): bool => $term['sign'] === '+' && $term['kind'] !== 'group')
            ->pluck('text')
            ->values()
            ->all();
    }

    /**
     * The file name a search of a single word could be, e.g. 'parts\3001.dat' -> '3001.dat'.
     */
    public static function fileName(string $input): ?string
    {
        $input = trim($input);

        if ($input === '' || str_starts_with($input, '-') || preg_match('/[\s"()+]/', $input)) {
            return null;
        }

        return basename(str_replace('\\', '/', $input));
    }

    /**
     * Prepare text for the fulltext index so that it matches normalized searches.
     *
     * Examples:
     *  "Brick  2 x  2 x  1" -> "Brick 2x2x1"
     *  "Cocoon  4 x  4 x  1.667" -> "Cocoon 4x4x1p667"
     *  "Set 375-2" -> "Set 375d2"
     *  "~_Brick  1 x  2" -> "Brick 1x2"
     */
    public static function indexText(?string $text): string
    {
        // The index keeps an underscore as part of a word, so the description prefixes would hide the first word
        return Str::squish(self::normalizeText(ltrim($text ?? '', '~_=|')));
    }

    /**
     * Split a search into normalized terms, leaving out those the index cannot match.
     *
     * @return list<array{sign: string, kind: 'word'|'phrase'|'group', text: string}>
     */
    protected static function terms(string $input): array
    {
        // Before splitting into terms so that unquoted dimensions stay together
        $input = self::joinDimensions(trim(Str::limit($input, 100, '', preserveWords: true)));

        $pattern = '/
            ([+-]?\([^()]+\)|[+-]?"[^"]+"|\S+)   # match groups, quoted phrases OR non-space sequences
        /x';

        preg_match_all($pattern, $input, $matches);

        $terms = [];
        foreach ($matches[0] as $token) {
            preg_match('/^([+-]?)(.*)$/s', trim($token), $parts);
            $term = self::normalizeToken($parts[2]);

            if (self::longestWordLength($term['text']) < self::MIN_WORD_LENGTH) {
                continue;
            }

            $terms[] = ['sign' => $parts[1] === '-' ? '-' : '+'] + $term;
        }

        return $terms;
    }

    /**
     * Normalize dimensions, decimal numbers and hyphenated words.
     */
    protected static function normalizeText(string $text): string
    {
        // The index splits words on a period or hyphen: 3.18 -> 3p18, 375-2 -> 375d2
        return preg_replace(
            ['/(?<=\d)\.(?=\d)/', '/(?<=\w)-(?=\w)/'],
            ['p', 'd'],
            self::joinDimensions($text)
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
     * Normalize a single term: lowercase it, and make a word the index splits, such as 3001.dat, a phrase.
     *
     * @return array{kind: 'word'|'phrase'|'group', text: string}
     */
    protected static function normalizeToken(string $token): array
    {
        // Only the words of a group are kept, so a stray parenthesis, quote or operator cannot break the boolean syntax
        if (strlen($token) > 1 && str_starts_with($token, '(') && str_ends_with($token, ')')) {
            $words = preg_split('/[^\p{L}\p{N}_]+/u', mb_strtolower(self::normalizeText($token)), -1, PREG_SPLIT_NO_EMPTY);

            return ['kind' => 'group', 'text' => '(' . implode(' ', $words) . ')'];
        }

        $isPhrase = strlen($token) > 1 && str_starts_with($token, '"') && str_ends_with($token, '"');
        $token = $isPhrase ? substr($token, 1, -1) : $token;

        // A trailing hyphen would be a boolean operator; the index text has no quotes
        $token = str_replace(['"', "'"], '', rtrim(trim($token), '-'));
        $token = mb_strtolower(self::normalizeText($token));

        $words = preg_split('/[^\p{L}\p{N}_]+/u', $token, -1, PREG_SPLIT_NO_EMPTY);
        $text = implode(' ', $words);

        return ['kind' => $isPhrase || count($words) > 1 ? 'phrase' : 'word', 'text' => $text];
    }

    /**
     * The length of the longest word in the text, as the index splits it.
     */
    protected static function longestWordLength(string $text): int
    {
        $words = preg_split('/[^\p{L}\p{N}_]+/u', $text, -1, PREG_SPLIT_NO_EMPTY);

        return max([0, ...array_map(mb_strlen(...), $words)]);
    }
}
