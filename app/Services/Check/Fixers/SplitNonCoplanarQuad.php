<?php

namespace App\Services\Check\Fixers;

/**
 * Splits a non-coplanar quad into two triangles, keeping its winding, along the diagonal whose
 * triangles' normals meet at the larger angle.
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
        $angles = $this->vector->splitAngles($this->points($tokens));

        return $this->splitFrom($tokens, $angles[1] > $angles[0] ? 1 : 0);
    }
}
