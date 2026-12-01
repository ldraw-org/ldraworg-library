<?php

namespace App\Services\Check\Fixers;

/**
 * Reorders a bowtie quad's vertices into a convex quad, or splits a concave quad into two triangles
 * along the diagonal from its reflex vertex.
 *
 * A bowtie's winding is ambiguous, so the reordered quad follows its larger lobe, or its first three
 * vertices when the lobes are equal.
 */
class RepairNonConvexQuad extends QuadFixer
{
    /** @var list<list<int>> the vertex orders that can uncross a bowtie */
    private const UNCROSSED_ORDERS = [[0, 1, 3, 2], [0, 2, 1, 3]];

    public function canFix(string $line): bool
    {
        $tokens = $this->quadTokens($line);

        return ! is_null($tokens) && ! is_null($this->repair($tokens));
    }

    public function fix(string $line): array
    {
        return $this->repair($this->quadTokens($line));
    }

    /**
     * @param list<string> $tokens
     * @return list<string>|null
     */
    protected function repair(array $tokens): ?array
    {
        $points = $this->points($tokens);

        if (! $this->hasDistinctPoints($points) || $this->vector->hasColinearPoints($points) !== false) {
            return null;
        }

        $order = $this->uncrossedOrder($points);

        if (! is_null($order)) {
            return [$this->polygon($tokens, $order)];
        }

        $reflex = $this->vector->reflexVertices($points);

        return count($reflex) === 1 ? $this->splitFrom($tokens, $reflex[0]) : null;
    }

    /**
     * @param list<array{float, float, float}> $points
     * @return list<int>|null
     */
    protected function uncrossedOrder(array $points): ?array
    {
        foreach (self::UNCROSSED_ORDERS as $order) {
            $reordered = array_map(fn (int $vertex): array => $points[$vertex], $order);

            if ($this->vector->hasColinearPoints($reordered) !== false || ! $this->vector->isConvexQuad($reordered)) {
                continue;
            }

            $normal = $this->vector->newellNormal($reordered);
            $winding = $this->vector->newellNormal($points);

            if ($this->vector->magnitude($winding) <= 1e-6 * $this->vector->magnitude($normal)) {
                $winding = $this->vector->newellNormal(array_slice($points, 0, 3));
            }

            return $this->vector->dot($normal, $winding) < 0
                ? [$order[0], $order[3], $order[2], $order[1]]
                : $order;
        }

        return null;
    }
}
