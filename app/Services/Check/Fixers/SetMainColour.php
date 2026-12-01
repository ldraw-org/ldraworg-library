<?php

namespace App\Services\Check\Fixers;

use App\Services\Check\Contracts\LineFixer;

/**
 * Changes colour 24 on type 1, 3 and 4 lines to the main colour, 16.
 */
class SetMainColour implements LineFixer
{
    public function canFix(string $line): bool
    {
        $tokens = explode(' ', $line);

        return in_array($tokens[0], ['1', '3', '4'], true) && ($tokens[1] ?? null) === '24';
    }

    public function fix(string $line): array
    {
        $tokens = explode(' ', $line);
        $tokens[1] = '16';

        return [implode(' ', $tokens)];
    }
}
