<?php

namespace App\Services\Check\Fixers;

use App\Services\Check\Contracts\LineFixer;
use App\Services\VectorMath;

/**
 * Base for fixers that rebuild a type 4 line from its own vertices, keeping each coordinate's original text.
 */
abstract class QuadFixer implements LineFixer
{
    public function __construct(
        protected VectorMath $vector,
    ) {
    }

    /**
     * The tokens of a well-formed type 4 line, or null.
     *
     * @return list<string>|null
     */
    protected function quadTokens(string $line): ?array
    {
        $tokens = explode(' ', $line);

        return count($tokens) === 14 && $tokens[0] === '4' ? $tokens : null;
    }

    /**
     * @param list<string> $tokens
     * @return list<array{float, float, float}>
     */
    protected function points(array $tokens): array
    {
        return array_map(
            fn (int $vertex): array => array_map('floatval', array_slice($tokens, 2 + 3 * $vertex, 3)),
            range(0, 3),
        );
    }

    /**
     * @param list<array{float, float, float}> $points
     */
    protected function hasDistinctPoints(array $points): bool
    {
        return count(array_unique(array_map('serialize', $points))) === count($points);
    }

    /**
     * A triangle or quad built from the given vertices of the original quad, in the given order.
     *
     * @param list<string> $tokens
     * @param list<int> $vertices
     */
    protected function polygon(array $tokens, array $vertices): string
    {
        $coordinates = array_merge(...array_map(
            fn (int $vertex): array => array_slice($tokens, 2 + 3 * $vertex, 3),
            $vertices,
        ));

        return implode(' ', [count($vertices) === 3 ? '3' : '4', $tokens[1], ...$coordinates]);
    }

    /**
     * Splits the quad along the diagonal from $vertex into two triangles with the quad's winding.
     *
     * @param list<string> $tokens
     * @return list<string>
     */
    protected function splitFrom(array $tokens, int $vertex): array
    {
        return [
            $this->polygon($tokens, [$vertex, ($vertex + 1) % 4, ($vertex + 2) % 4]),
            $this->polygon($tokens, [$vertex, ($vertex + 2) % 4, ($vertex + 3) % 4]),
        ];
    }
}
