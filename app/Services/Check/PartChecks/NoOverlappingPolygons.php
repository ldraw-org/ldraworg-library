<?php

namespace App\Services\Check\PartChecks;

use App\Services\Check\BaseCheck;
use App\Services\Check\Enums\PartError;
use App\Services\Check\Enums\QuadShape;
use App\Services\LDraw\PolygonOverlapFinder;
use App\Services\VectorMath;

/**
 * Reports each type 3 or 4 line that lies on top of an earlier one. Lines ValidLines finds a geometry
 * error in are skipped, and subfile geometry is not resolved.
 */
class NoOverlappingPolygons extends BaseCheck
{
    private float $coplanarAngleError;

    public function __construct(
        protected VectorMath $vector,
        protected PolygonOverlapFinder $finder,
    ) {
        $this->coplanarAngleError = (float) config('ldraw.check.coplanar_angle_error');
    }

    public function check(): iterable
    {
        $polygons = [];
        $texts = [];
        $unclipped = [];
        $alternatives = [];
        $noClip = false;
        // Texmap blocks are numbered: a block's textured lines have its number and its fallback lines the
        // negative, since a renderer draws only one of the two
        $blocks = 0;
        $section = 0;
        $textureNext = false;

        foreach ($this->part->bodyLines() as $line) {
            $isTextured = $textureNext;
            $textureNext = false;

            if ($line['linetype'] == 0) {
                switch ($line['meta'] ?? null) {
                    case 'bfc':
                        $noClip = match ($line['bfc']) {
                            'NOCLIP' => true,
                            'CLIP' => false,
                            default => $noClip,
                        };
                        break;
                    case 'texmap':
                        switch ($line['command']) {
                            case 'START':
                                $section = ++$blocks;
                                break;
                            case 'NEXT':
                                $textureNext = true;
                                break;
                            case 'FALLBACK':
                                $section = -$blocks;
                                break;
                            case 'END':
                                $section = 0;
                                break;
                        }
                        break;
                }

                if (($line['meta'] ?? null) !== 'texmap_geometry') {
                    continue;
                }
            }

            $geometry = $line['linetype'] == 0 ? $line['line'] : $line;
            if (! in_array($geometry['linetype'], ['3', '4'])) {
                continue;
            }

            $points = $this->points($geometry);
            if (! $this->isValidPolygon($points)) {
                continue;
            }

            $number = $line['line_number'];
            $polygons[$number] = $points;
            $texts[$number] = $line['text'];
            if ($noClip) {
                $unclipped[$number] = true;
            }
            if ($section !== 0 && ! $isTextured) {
                $alternatives[$number] = $section;
            }
        }

        foreach ($this->finder->find($polygons, $unclipped, $alternatives) as $number => $other) {
            yield $this->error(
                PartError::OverlappingPolygons,
                line_number: $number,
                value: (string) $other,
                text: "{$texts[$number]} (overlaps line {$other})",
            );
        }
    }

    /**
     * @param array<string, mixed> $line
     * @return list<array{float, float, float}>
     */
    private function points(array $line): array
    {
        return array_map(
            fn (int $n): array => [(float) $line["x{$n}"], (float) $line["y{$n}"], (float) $line["z{$n}"]],
            range(1, (int) $line['linetype']),
        );
    }

    /**
     * @param list<array{float, float, float}> $points
     */
    private function isValidPolygon(array $points): bool
    {
        foreach ($points as $i => $point) {
            if (in_array($point, array_slice($points, $i + 1))) {
                return false;
            }
        }

        return $this->vector->hasColinearPoints($points) === false
            && (count($points) === 3
                || ($this->vector->quadShape($points) === QuadShape::Convex
                    && $this->vector->getMaxCoplanarAngle($points) <= $this->coplanarAngleError));
    }
}
