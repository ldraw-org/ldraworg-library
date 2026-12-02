<?php

namespace App\Services\Check\PartChecks;

use App\Services\Check\BaseCheck;
use App\Services\Check\Enums\PartError;
use App\Services\Check\Enums\QuadShape;
use App\Services\Check\Traits\ReadsGeometryLines;
use App\Services\LDraw\PolygonOverlapFinder;
use App\Services\VectorMath;

/**
 * Reports each type 3 or 4 line that lies on top of an earlier one. Lines ValidLines finds a geometry
 * error in are skipped, and subfile geometry is not resolved.
 */
class NoOverlappingPolygons extends BaseCheck
{
    use ReadsGeometryLines;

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
        $alternatives = [];

        foreach ($this->geometryLines() as $number => $line) {
            if (! in_array($line['type'], [3, 4], true) || ! $this->isValidPolygon($line['points'])) {
                continue;
            }

            $polygons[$number] = $line['points'];
            $texts[$number] = $line['text'];
            if ($line['section'] !== 0) {
                $alternatives[$number] = $line['section'];
            }
        }

        foreach ($this->finder->find($polygons, $alternatives) as $number => $other) {
            yield $this->error(
                PartError::OverlappingPolygons,
                line_number: $number,
                value: (string) $other,
                text: "{$texts[$number]} (overlaps line {$other})",
            );
        }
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
