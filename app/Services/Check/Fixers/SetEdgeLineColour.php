<?php

namespace App\Services\Check\Fixers;

use App\Services\Check\Contracts\LineFixer;

/**
 * Sets type 2 and 5 lines to the edge colour, 24.
 */
class SetEdgeLineColour implements LineFixer
{
    public function canFix(string $line): bool
    {
        $tokens = explode(' ', $line);

        return in_array($tokens[0], ['2', '5'], true) && isset($tokens[1]) && $tokens[1] !== '24';
    }

    public function fix(string $line): array
    {
        $tokens = explode(' ', $line);
        $tokens[1] = '24';

        return [implode(' ', $tokens)];
    }
}
