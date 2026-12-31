<?php

namespace App\Services\LDraw;

/**
 * The area covered by a set of polygons, whatever their colours, whichever way they face and however
 * the area is divided into polygons.
 *
 * @phpstan-type Point array{float, float, float}
 * @phpstan-type Point2d array{float, float}
 * @phpstan-type Piece array{list<Point2d>, float, float, float, float} its corners, min x, min y, max x, max y
 * @phpstan-type Face array{points: list<Point>, normal: Point, min: Point, max: Point}
 */
class Surface
{
    private const FACES_PER_CELL = 8;

    /** Distance, in LDU, within which a point counts as on a line */
    private const ON_LINE = 1e-6;

    /** Faces whose normals' cosine is below this never cover one another */
    private const MIN_COSINE = 0.9;

    /** Pieces narrower than this, in LDU, are rounding noise and dropped while subtracting */
    private const NOISE_WIDTH = 1e-4;

    /** @var list<Face> */
    private array $faces = [];

    /** @var array<int, list<int>> cell => faces */
    private array $grid = [];

    /** @var array{int, int} the axes the grid covers */
    private array $axes = [0, 1];

    /** @var array{float, float} */
    private array $gridStart = [0.0, 0.0];

    /** @var array{float, float} */
    private array $cellSize = [1.0, 1.0];

    private int $columns = 1;

    /**
     * @param list<list<Point>> $polygons
     */
    public function __construct(array $polygons)
    {
        foreach ($polygons as $points) {
            foreach ($this->flatConvexPolygons($points) as $polygon) {
                $normal = $this->normal($polygon);
                if ($normal === null) {
                    continue;
                }
                [$xs, $ys, $zs] = [array_column($polygon, 0), array_column($polygon, 1), array_column($polygon, 2)];
                $this->faces[] = [
                    'points' => $polygon,
                    'normal' => $normal,
                    'min' => [min($xs), min($ys), min($zs)],
                    'max' => [max($xs), max($ys), max($zs)],
                ];
            }
        }

        $this->buildGrid();
    }

    /**
     * The pieces of this surface further than the tolerance from the other one. Pieces no wider than
     * the tolerance are ignored.
     *
     * @param int $steps the comparisons of a piece with a face still allowed, reduced by the number made
     * @return list<array{points: list<Point>, area: float}>|null null when the steps ran out
     */
    public function outside(Surface $other, float $tolerance, int &$steps): ?array
    {
        $outside = [];

        foreach ($this->faces as $face) {
            $origin = $face['points'][0];
            $across = $this->unit($this->subtract($face['points'][1], $origin));
            if ($across === null) {
                continue;
            }
            $up = $this->cross($face['normal'], $across);
            $pieces = [$this->piece($this->project($face['points'], $origin, $across, $up))];

            foreach ($other->facesNear($face, $tolerance) as $cover) {
                $steps -= count($pieces);
                if ($steps < 0) {
                    return null;
                }
                $pieces = $this->uncovered($pieces, $cover, $face, $across, $up, $tolerance);
                if ($pieces === []) {
                    break;
                }
            }

            foreach ($pieces as [$piece]) {
                [$area, $width] = $this->areaAndWidth($piece);
                if ($width > $tolerance) {
                    $outside[] = [
                        'points' => array_map(
                            fn (array $p): array => [
                                $origin[0] + $p[0] * $across[0] + $p[1] * $up[0],
                                $origin[1] + $p[0] * $across[1] + $p[1] * $up[1],
                                $origin[2] + $p[0] * $across[2] + $p[1] * $up[2],
                            ],
                            $piece
                        ),
                        'area' => $area,
                    ];
                }
            }
        }

        return $outside;
    }

    /**
     * What is left of a face's pieces after removing what the cover lies within the tolerance of.
     *
     * @param list<Piece> $pieces
     * @param Face $cover
     * @param Face $face
     * @param Point $across
     * @param Point $up
     * @return list<Piece>
     */
    private function uncovered(array $pieces, array $cover, array $face, array $across, array $up, float $tolerance): array
    {
        $cosine = $this->dot($face['normal'], $cover['normal']);
        if (abs($cosine) < self::MIN_COSINE) {
            return $pieces;
        }

        $origin = $face['points'][0];
        $outline = $this->project($cover['points'], $origin, $across, $up);
        if ($cosine < 0) {
            $outline = array_reverse($outline);
        }
        $corners = count($outline);
        [, $minX, $minY, $maxX, $maxY] = $this->piece($outline);

        // The cover's height above the face at (x, y) is ($height - x * $slopeX - y * $slopeY) / $cosine
        $height = $this->dot($this->subtract($cover['points'][0], $origin), $cover['normal']);
        $slopeX = $this->dot($cover['normal'], $across);
        $slopeY = $this->dot($cover['normal'], $up);

        $left = [];
        foreach ($pieces as $piece) {
            if ($piece[1] >= $maxX || $piece[2] >= $maxY || $piece[3] <= $minX || $piece[4] <= $minY) {
                $left[] = $piece;
                continue;
            }

            $inside = $piece[0];
            $cutOff = [];
            for ($i = 0; $i < $corners && $inside !== []; $i++) {
                [$inside, $rest] = $this->split($inside, $outline[$i], $outline[($i + 1) % $corners]);
                if ($rest !== []) {
                    $cutOff[] = $rest;
                }
            }

            $isCovered = $inside !== [];
            foreach ($inside as [$x, $y]) {
                if (abs(($height - $x * $slopeX - $y * $slopeY) / $cosine) > $tolerance) {
                    $isCovered = false;
                    break;
                }
            }

            if (! $isCovered) {
                $left[] = $piece;
                continue;
            }
            foreach ($cutOff as $rest) {
                if ($this->areaAndWidth($rest)[1] > self::NOISE_WIDTH) {
                    $left[] = $this->piece($rest);
                }
            }
        }

        return $left;
    }

    /**
     * @param list<Point2d> $shape
     * @return Piece
     */
    private function piece(array $shape): array
    {
        [$xs, $ys] = [array_column($shape, 0), array_column($shape, 1)];

        return [$shape, min($xs), min($ys), max($xs), max($ys)];
    }

    /**
     * The faces whose bounds are within the distance of the face's.
     *
     * @param Face $face
     * @return iterable<Face>
     */
    private function facesNear(array $face, float $distance): iterable
    {
        [$minX, $minY, $minZ] = $face['min'];
        [$maxX, $maxY, $maxZ] = $face['max'];
        $seen = [];

        foreach ($this->cells($face['min'], $face['max'], $distance) as $cell) {
            foreach ($this->grid[$cell] ?? [] as $id) {
                if (isset($seen[$id])) {
                    continue;
                }
                $seen[$id] = true;
                $near = $this->faces[$id];
                if ($near['min'][0] <= $maxX + $distance && $near['max'][0] >= $minX - $distance
                    && $near['min'][1] <= $maxY + $distance && $near['max'][1] >= $minY - $distance
                    && $near['min'][2] <= $maxZ + $distance && $near['max'][2] >= $minZ - $distance
                ) {
                    yield $near;
                }
            }
        }
    }

    private function buildGrid(): void
    {
        if ($this->faces === []) {
            return;
        }

        $mins = array_column($this->faces, 'min');
        $maxes = array_column($this->faces, 'max');
        $starts = [];
        $lengths = [];
        foreach ([0, 1, 2] as $axis) {
            $starts[$axis] = min(array_column($mins, $axis));
            $lengths[$axis] = max(array_column($maxes, $axis)) - $starts[$axis];
        }
        // The grid covers the two longest axes
        arsort($lengths);
        $this->axes = array_slice(array_keys($lengths), 0, 2);
        $this->columns = max(1, (int) sqrt(count($this->faces) / self::FACES_PER_CELL));
        foreach ($this->axes as $i => $axis) {
            $this->gridStart[$i] = $starts[$axis];
            $this->cellSize[$i] = max($lengths[$axis] / $this->columns, self::ON_LINE);
        }

        foreach ($this->faces as $id => $face) {
            foreach ($this->cells($face['min'], $face['max'], 0.0) as $cell) {
                $this->grid[$cell][] = $id;
            }
        }
    }

    /**
     * @param Point $min
     * @param Point $max
     * @return list<int>
     */
    private function cells(array $min, array $max, float $margin): array
    {
        $ranges = [];
        foreach ($this->axes as $i => $axis) {
            $ranges[$i] = [
                $this->cellIndex($min[$axis] - $margin, $i),
                $this->cellIndex($max[$axis] + $margin, $i),
            ];
        }

        $cells = [];
        for ($column = $ranges[0][0]; $column <= $ranges[0][1]; $column++) {
            for ($row = $ranges[1][0]; $row <= $ranges[1][1]; $row++) {
                $cells[] = $column * $this->columns + $row;
            }
        }

        return $cells;
    }

    private function cellIndex(float $position, int $side): int
    {
        $index = (int) floor(($position - $this->gridStart[$side]) / $this->cellSize[$side]);

        return max(0, min($this->columns - 1, $index));
    }

    /**
     * The polygon itself, or two triangles for a quad that is concave or not flat.
     *
     * @param list<Point> $points
     * @return list<list<Point>>
     */
    private function flatConvexPolygons(array $points): array
    {
        if (count($points) !== 4) {
            return [$points];
        }

        $normal = $this->normal($points);
        $turns = [];
        foreach ([0, 1, 2, 3] as $i) {
            $turns[$i] = $normal === null ? 0.0 : $this->dot($normal, $this->cross(
                $this->subtract($points[$i], $points[($i + 3) % 4]),
                $this->subtract($points[($i + 1) % 4], $points[$i]),
            ));
        }
        $isFlat = $normal !== null
            && abs($this->dot($normal, $this->subtract($points[1], $points[0]))) < 0.002;

        if ($isFlat && min($turns) >= 0) {
            return [$points];
        }

        // A concave quad is split at its concave corner
        return min($turns[1], $turns[3]) < 0
            ? [[$points[1], $points[2], $points[3]], [$points[1], $points[3], $points[0]]]
            : [[$points[0], $points[1], $points[2]], [$points[0], $points[2], $points[3]]];
    }

    /**
     * The parts of the convex shape on the left and on the right of the line.
     *
     * @param list<Point2d> $shape
     * @param Point2d $from
     * @param Point2d $to
     * @return array{list<Point2d>, list<Point2d>}
     */
    private function split(array $shape, array $from, array $to): array
    {
        $dx = $to[0] - $from[0];
        $dy = $to[1] - $from[1];
        $length = sqrt($dx * $dx + $dy * $dy);
        if ($length < self::ON_LINE) {
            return [$shape, []];
        }

        $sides = [];
        foreach ($shape as [$x, $y]) {
            $sides[] = ($dx * ($y - $from[1]) - $dy * ($x - $from[0])) / $length;
        }
        if (min($sides) >= -self::ON_LINE) {
            return [$shape, []];
        }
        if (max($sides) <= self::ON_LINE) {
            return [[], $shape];
        }

        $left = [];
        $right = [];
        $count = count($shape);
        foreach ($shape as $i => $point) {
            $j = ($i + 1) % $count;
            if ($sides[$i] >= 0) {
                $left[] = $point;
            }
            if ($sides[$i] <= 0) {
                $right[] = $point;
            }
            if ($sides[$i] * $sides[$j] < 0) {
                $t = $sides[$i] / ($sides[$i] - $sides[$j]);
                $crossing = [
                    $point[0] + $t * ($shape[$j][0] - $point[0]),
                    $point[1] + $t * ($shape[$j][1] - $point[1]),
                ];
                $left[] = $crossing;
                $right[] = $crossing;
            }
        }

        return [$left, $right];
    }

    /**
     * @param list<Point2d> $shape
     * @return array{float, float} the width is that of a long strip with the same area and perimeter
     */
    private function areaAndWidth(array $shape): array
    {
        $doubleArea = 0.0;
        $perimeter = 0.0;
        [$x0, $y0] = $shape[count($shape) - 1];
        foreach ($shape as [$x, $y]) {
            $doubleArea += $x0 * $y - $x * $y0;
            $perimeter += sqrt(($x - $x0) ** 2 + ($y - $y0) ** 2);
            [$x0, $y0] = [$x, $y];
        }
        $doubleArea = abs($doubleArea);

        return [$doubleArea / 2, $perimeter > 0 ? $doubleArea / $perimeter : 0.0];
    }

    /**
     * @param list<Point> $points
     * @param Point $origin
     * @param Point $across
     * @param Point $up
     * @return list<Point2d>
     */
    private function project(array $points, array $origin, array $across, array $up): array
    {
        $projected = [];
        foreach ($points as $point) {
            $offset = $this->subtract($point, $origin);
            $projected[] = [$this->dot($offset, $across), $this->dot($offset, $up)];
        }

        return $projected;
    }

    /**
     * The unit normal, from a quad's diagonals, or null when the polygon has no area.
     *
     * @param list<Point> $points
     * @return Point|null
     */
    private function normal(array $points): ?array
    {
        return $this->unit(count($points) === 4
            ? $this->cross($this->subtract($points[2], $points[0]), $this->subtract($points[3], $points[1]))
            : $this->cross($this->subtract($points[1], $points[0]), $this->subtract($points[2], $points[0])));
    }

    /**
     * @param Point $a
     * @return Point|null
     */
    private function unit(array $a): ?array
    {
        $length = sqrt($this->dot($a, $a));

        return $length < 1e-5 ? null : [$a[0] / $length, $a[1] / $length, $a[2] / $length];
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
