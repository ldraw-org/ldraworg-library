<?php

namespace App\Services\LDraw;

/**
 * Finds polygons that lie on top of one another: in the same plane, facing the same way and sharing some
 * area, whatever their colours. Back to back polygons only count when one of them isn't clipped.
 *
 * Polygons must be convex, flat and have an area.
 *
 * @phpstan-type Point array{float, float, float}
 */
class PolygonOverlapFinder
{
    private const POLYGONS_PER_CELL = 8;

    private float $planeDistance;
    private float $overlapDepth;
    private float $minCosine;

    /** @var array<int, list<Point>> */
    private array $polygons = [];

    /** @var array<int, list<float>> polygon => min x, y, z, max x, y, z */
    private array $bounds = [];

    /** @var array<int, Point> */
    private array $normals = [];

    public function __construct()
    {
        $this->planeDistance = (float) config('ldraw.check.overlap_plane_distance');
        $this->overlapDepth = (float) config('ldraw.check.overlap_depth');
        $this->minCosine = cos(deg2rad((float) config('ldraw.check.coplanar_angle_warning')));
    }

    /**
     * Each polygon that overlaps an earlier one, with the first one found.
     *
     * @param array<int, list<Point>> $polygons
     * @param array<int, true> $unclipped polygons drawn from both sides
     * @param array<int, int> $alternatives polygons never drawn together with those of the negated number
     * @return array<int, int>
     */
    public function find(array $polygons, array $unclipped = [], array $alternatives = []): array
    {
        if (count($polygons) < 2) {
            return [];
        }

        $this->polygons = $polygons;
        foreach ($polygons as $id => $points) {
            [$xs, $ys, $zs] = [array_column($points, 0), array_column($points, 1), array_column($points, 2)];
            $this->bounds[$id] = [min($xs), min($ys), min($zs), max($xs), max($ys), max($zs)];
            $this->normals[$id] = $this->normal($points);
        }

        // The grid covers the two longest axes
        $lengths = [];
        $starts = [];
        foreach ([0, 1, 2] as $axis) {
            $starts[$axis] = min(array_column($this->bounds, $axis));
            $lengths[$axis] = max(array_column($this->bounds, $axis + 3)) - $starts[$axis];
        }
        arsort($lengths);
        [$across, $up] = array_keys($lengths);
        $columns = max(1, (int) sqrt(count($polygons) / self::POLYGONS_PER_CELL));
        $width = max($lengths[$across] / $columns, $this->planeDistance);
        $height = max($lengths[$up] / $columns, $this->planeDistance);

        $grid = [];
        $overlaps = [];
        foreach ($polygons as $id => $points) {
            $bounds = $this->bounds[$id];
            $lastColumn = min($columns - 1, (int) (($bounds[$across + 3] - $starts[$across]) / $width));
            $lastRow = min($columns - 1, (int) (($bounds[$up + 3] - $starts[$up]) / $height));
            $cells = [];
            for ($i = min($lastColumn, (int) (($bounds[$across] - $starts[$across]) / $width)); $i <= $lastColumn; $i++) {
                for ($j = min($lastRow, (int) (($bounds[$up] - $starts[$up]) / $height)); $j <= $lastRow; $j++) {
                    $cells[] = $i * $columns + $j;
                }
            }

            $checked = [];
            foreach ($cells as $cell) {
                foreach ($grid[$cell] ?? [] as $other) {
                    if (isset($overlaps[$id]) || isset($checked[$other]) || ! $this->boundsMeet($bounds, $this->bounds[$other])) {
                        continue;
                    }
                    $checked[$other] = true;
                    if (isset($alternatives[$id], $alternatives[$other]) && $alternatives[$id] === -$alternatives[$other]) {
                        continue;
                    }
                    if ($this->overlaps($id, $other, isset($unclipped[$id]) || isset($unclipped[$other]))) {
                        $overlaps[$id] = $other;
                    }
                }
                $grid[$cell][] = $id;
            }
        }

        $this->polygons = $this->bounds = $this->normals = [];

        return $overlaps;
    }

    /**
     * @param list<float> $a
     * @param list<float> $b
     */
    private function boundsMeet(array $a, array $b): bool
    {
        return $a[0] <= $b[3] + $this->planeDistance && $b[0] <= $a[3] + $this->planeDistance
            && $a[1] <= $b[4] + $this->planeDistance && $b[1] <= $a[4] + $this->planeDistance
            && $a[2] <= $b[5] + $this->planeDistance && $b[2] <= $a[5] + $this->planeDistance;
    }

    private function overlaps(int $first, int $second, bool $anyFacing): bool
    {
        $cosine = $this->dot($this->normals[$first], $this->normals[$second]);
        if (($anyFacing ? abs($cosine) : $cosine) < $this->minCosine) {
            return false;
        }

        $a = $this->polygons[$first];
        $b = $this->polygons[$second];

        return ($this->isInPlane($a, $b[0], $this->normals[$second]) || $this->isInPlane($b, $a[0], $this->normals[$first]))
            && ! $this->isSeparatedByEdge($a, $this->normals[$first], $b)
            && ! $this->isSeparatedByEdge($b, $this->normals[$second], $a);
    }

    /**
     * @param list<Point> $points
     * @param Point $origin
     * @param Point $normal
     */
    private function isInPlane(array $points, array $origin, array $normal): bool
    {
        return array_all(
            $points,
            fn (array $point): bool => abs($this->dot($this->subtract($point, $origin), $normal)) <= $this->planeDistance,
        );
    }

    /**
     * Whether an edge of the polygon has none of the other polygon more than the overlap depth inside it.
     *
     * @param list<Point> $points
     * @param Point $normal
     * @param list<Point> $other
     */
    private function isSeparatedByEdge(array $points, array $normal, array $other): bool
    {
        $count = count($points);
        foreach ($points as $i => $from) {
            $edge = $this->subtract($points[($i + 1) % $count], $from);
            $inward = $this->cross($normal, $edge);
            $threshold = $this->overlapDepth * sqrt($this->dot($edge, $edge));
            if (array_all($other, fn (array $point): bool => $this->dot($this->subtract($point, $from), $inward) <= $threshold)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The unit normal, from the diagonals of a quad, pointing the way the polygon's winding faces.
     *
     * @param list<Point> $points
     * @return Point
     */
    private function normal(array $points): array
    {
        $normal = $this->cross(
            $this->subtract($points[2], $points[0]),
            $this->subtract($points[3] ?? $points[0], $points[1]),
        );
        $length = sqrt($this->dot($normal, $normal));

        return [$normal[0] / $length, $normal[1] / $length, $normal[2] / $length];
    }

    /**
     * @param Point $a
     * @param Point $b
     * @return Point
     */
    private function subtract(array $a, array $b): array
    {
        return [$a[0] - $b[0], $a[1] - $b[1], $a[2] - $b[2]];
    }

    /**
     * @param Point $a
     * @param Point $b
     */
    private function dot(array $a, array $b): float
    {
        return $a[0] * $b[0] + $a[1] * $b[1] + $a[2] * $b[2];
    }

    /**
     * @param Point $a
     * @param Point $b
     * @return Point
     */
    private function cross(array $a, array $b): array
    {
        return [
            $a[1] * $b[2] - $a[2] * $b[1],
            $a[2] * $b[0] - $a[0] * $b[2],
            $a[0] * $b[1] - $a[1] * $b[0],
        ];
    }
}
