<?php

namespace App\Services\Check\Fixers;

use App\Services\Check\Enums\QuadShape;

/**
 * Reorders a bowtie quad's vertices into a convex quad, or splits a concave quad into two triangles
 * along its inside diagonal.
 */
class RepairNonConvexQuad extends QuadFixer
{
    public function canFix(string $line): bool
    {
        $tokens = $this->quadTokens($line);

        return ! is_null($tokens) && ! is_null($this->shape($tokens));
    }

    public function fix(string $line): array
    {
        $tokens = $this->quadTokens($line);

        return array_map(
            fn (array $vertices): string => $this->polygon($tokens, $vertices),
            $this->shape($tokens)->repairedVertexOrders(),
        );
    }

    /**
     * The quad's shape, or null when it has nothing to repair or is too degenerate to classify.
     *
     * @param list<string> $tokens
     */
    protected function shape(array $tokens): ?QuadShape
    {
        $points = $this->points($tokens);

        if (! $this->hasDistinctPoints($points) || $this->vector->hasColinearPoints($points) !== false) {
            return null;
        }

        $shape = $this->vector->quadShape($points);

        return $shape === QuadShape::Convex ? null : $shape;
    }
}
