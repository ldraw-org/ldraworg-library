<?php

namespace App\Services\Check\PartChecks;

use App\Services\Check\BaseCheck;
use App\Services\Check\Enums\PartError;
use App\Services\Check\Traits\ReadsGeometryLines;

/**
 * Reports each type 2 to 5 line with the same type and points, in any order, as an earlier one. A type 5
 * line's control points don't matter: lines between the same two points are already on top of each other.
 */
class NoIdenticalLines extends BaseCheck
{
    use ReadsGeometryLines;

    public function check(): iterable
    {
        /** @var array<string, array<int, int>> $seen key => section => first line number */
        $seen = [];

        foreach ($this->geometryLines() as $number => $line) {
            $key = $this->key($line['type'], $line['points']);
            $section = $line['section'];
            $earlier = $seen[$key] ?? [];
            $seen[$key][$section] ??= $number;

            if ($section !== 0) {
                // A texmap's textured lines and its fallback lines are never drawn together
                unset($earlier[-$section]);
            }
            if ($earlier !== []) {
                $other = min($earlier);
                yield $this->error(
                    PartError::IdenticalLines,
                    line_number: $number,
                    value: (string) $other,
                    text: "{$line['text']} (identical to line {$other})",
                );
            }
        }
    }

    /**
     * @param list<array{float, float, float}> $points
     */
    private function key(int $type, array $points): string
    {
        $vertices = array_map(
            // -0 is the same as 0; opcache optimizes away adding 0.0 to normalize it
            fn (array $point): string => implode(' ', array_map(fn (float $value): float => $value == 0 ? 0.0 : $value, $point)),
            $type === 5 ? array_slice($points, 0, 2) : $points,
        );
        sort($vertices, SORT_STRING);

        return implode(',', [$type, ...$vertices]);
    }
}
