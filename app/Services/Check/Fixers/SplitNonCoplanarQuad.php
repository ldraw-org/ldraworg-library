<?php

namespace App\Services\Check\Fixers;

/**
 * Splits a non-coplanar quad into two triangles along its shorter diagonal, keeping its winding.
 */
class SplitNonCoplanarQuad extends QuadFixer
{
    public function canFix(string $line): bool
    {
        $tokens = $this->quadTokens($line);

        return ! is_null($tokens) && $this->hasDistinctPoints($this->points($tokens));
    }

    public function fix(string $line): array
    {
        $tokens = $this->quadTokens($line);
        $points = $this->points($tokens);

        $from = $this->vector->distance($points[0], $points[2]) <= $this->vector->distance($points[1], $points[3]) ? 0 : 1;

        return $this->splitFrom($tokens, $from);
    }
}
