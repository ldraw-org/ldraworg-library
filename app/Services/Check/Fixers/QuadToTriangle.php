<?php

namespace App\Services\Check\Fixers;

/**
 * Turns a quad with one repeated vertex, or one vertex in line with its neighbours, into a triangle.
 * Dropping that vertex keeps the quad's area and winding.
 */
class QuadToTriangle extends QuadFixer
{
    public function canFix(string $line): bool
    {
        $tokens = $this->quadTokens($line);

        return ! is_null($tokens) && ! is_null($this->droppableVertex($this->points($tokens)));
    }

    public function fix(string $line): array
    {
        $tokens = $this->quadTokens($line);
        $drop = $this->droppableVertex($this->points($tokens));

        return [$this->polygon($tokens, array_values(array_diff(range(0, 3), [$drop])))];
    }

    /**
     * @param list<array{float, float, float}> $points
     */
    protected function droppableVertex(array $points): ?int
    {
        // Opposite corners meeting leaves no area to keep
        if ($points[0] == $points[2] || $points[1] == $points[3]) {
            return null;
        }

        $repeated = array_keys(array_filter(range(0, 3), fn (int $i): bool => $points[$i] == $points[($i + 3) % 4]));

        if ($repeated !== []) {
            return count($repeated) === 1 ? $repeated[0] : null;
        }

        $maxAngle = (float) config('ldraw.check.max_point_angle');
        $minAngle = (float) config('ldraw.check.min_point_angle');

        $inLine = array_keys(array_filter(range(0, 3), function (int $i) use ($points, $maxAngle, $minAngle): bool {
            $angle = $this->vector->angleAtVertex($points[($i + 3) % 4], $points[$i], $points[($i + 1) % 4]);

            return $angle > $maxAngle || $angle < $minAngle;
        }));

        return count($inLine) === 1 ? $inLine[0] : null;
    }
}
