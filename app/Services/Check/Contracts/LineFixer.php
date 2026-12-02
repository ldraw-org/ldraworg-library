<?php

namespace App\Services\Check\Contracts;

/**
 * Rewrites one LDraw line to clear a check error. Lines are parser-normalized (single spaces) and,
 * for texmap fallback geometry, have had their "0 !: " prefix removed.
 */
interface LineFixer
{
    public function canFix(string $line): bool;

    /**
     * Only called when canFix() is true.
     *
     * @return list<string> the replacement lines, none to remove the line
     */
    public function fix(string $line): array;
}
