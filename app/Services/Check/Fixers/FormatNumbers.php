<?php

namespace App\Services\Check\Fixers;

use App\Services\Check\Contracts\LineFixer;
use App\Services\Check\PartChecks\ValidLines;

/**
 * Rounds numbers to 5 decimal places and strips leading and trailing zeros.
 */
class FormatNumbers implements LineFixer
{
    private const DECIMAL_PLACES = 5;
    private const NUMBER_PATTERN = '~^-?(?:\d+\.?\d*|\.\d+)$~';

    public function canFix(string $line): bool
    {
        foreach (explode(' ', $line) as $token) {
            if ($this->needsFormatting($token)) {
                return true;
            }
        }

        return false;
    }

    public function fix(string $line): array
    {
        $tokens = array_map(
            fn (string $token): string => $this->needsFormatting($token) ? $this->format($token) : $token,
            explode(' ', $line),
        );

        return [implode(' ', $tokens)];
    }

    protected function needsFormatting(string $token): bool
    {
        return preg_match(self::NUMBER_PATTERN, $token) === 1
            && (preg_match(ValidLines::DECIMAL_PRECISION_PATTERN, $token) === 1
                || preg_match(ValidLines::TRAILING_ZEROS_PATTERN, $token) === 1
                || preg_match(ValidLines::LEADING_ZEROS_PATTERN, $token) === 1);
    }

    protected function format(string $number): string
    {
        $formatted = number_format(round((float) $number, self::DECIMAL_PLACES), self::DECIMAL_PLACES, '.', '');
        $formatted = rtrim(rtrim($formatted, '0'), '.');

        return $formatted === '-0' ? '0' : $formatted;
    }
}
