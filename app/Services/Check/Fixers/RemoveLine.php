<?php

namespace App\Services\Check\Fixers;

use App\Services\Check\Contracts\LineFixer;

/**
 * Removes a line that repeats an earlier one.
 */
class RemoveLine implements LineFixer
{
    public function canFix(string $line): bool
    {
        return true;
    }

    public function fix(string $line): array
    {
        return [];
    }
}
