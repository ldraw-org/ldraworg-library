<?php

namespace App\Services\LDraw;

/**
 * Finds the overlaps among one plane's polygons of one colour, as counter-clockwise convex 2D polygons.
 *
 * A polygon is covered when the rest together cover all of it. Two polygons that overlap in part can be
 * united: the union of overlapping convex polygons is star-shaped, so it has a single outline.
 */
class PlanarOverlaps
{
    /** Distance, in LDU, within which a point counts as on a line */
    private const ON_LINE = 1e-6;

    /** The most of a polygon's area that slivers narrower than the tolerance may leave uncovered */
    private const SLIVER_SHARE = 0.01;

    private const POLYGONS_PER_CELL = 8;

    /** @var array<int, list<int>> cell => polygons */
    private array $grid = [];

    /** @var array<int, list<int>> */
    private array $polygons = [];

    /** @var array<int, float> */
    private array $left = [];

    /** @var array<int, float> */
    private array $right = [];

    /** @var array<int, float> */
    private array $bottom = [];

    /** @var array<int, float> */
    private array $top = [];

    private float $minX;
    private float $minY;
    private float $cellWidth;
    private float $cellHeight;
    private int $columns;

    /**
     * @param array<int, array{float, float}> $points vertex => point
     * @param array<int, list<int>> $polygons polygon => vertices
     * @param float $tolerance the depth or width, in LDU, up to which an overlap or gap is ignored
     */
    public function __construct(
        private array $points,
        array $polygons,
        private readonly float $tolerance,
    ) {
        $xs = array_column($points, 0);
        $ys = array_column($points, 1);
        $this->minX = min($xs);
        $this->minY = min($ys);
        $this->columns = max(1, (int) sqrt(count($polygons) / self::POLYGONS_PER_CELL));
        $this->cellWidth = max((max($xs) - $this->minX) / $this->columns, self::ON_LINE);
        $this->cellHeight = max((max($ys) - $this->minY) / $this->columns, self::ON_LINE);

        foreach ($polygons as $id => $vertices) {
            $this->add($id, $vertices);
        }
    }

    /**
     * @param list<int> $vertices
     */
    public function add(int $id, array $vertices): void
    {
        $this->polygons[$id] = $vertices;
        $shape = $this->shape($vertices);
        $xs = array_column($shape, 0);
        $ys = array_column($shape, 1);
        $this->left[$id] = min($xs);
        $this->right[$id] = max($xs);
        $this->bottom[$id] = min($ys);
        $this->top[$id] = max($ys);
        foreach ($this->cells($id) as $cell) {
            $this->grid[$cell][] = $id;
        }
    }

    public function remove(int $id): void
    {
        unset($this->polygons[$id], $this->left[$id], $this->right[$id], $this->bottom[$id], $this->top[$id]);
    }

    /**
     * @param array{float, float} $point
     */
    public function addPoint(int $vertex, array $point): void
    {
        $this->points[$vertex] = $point;
    }

    /**
     * @return list<int>
     */
    public function smallestFirst(): array
    {
        $areas = array_map(fn (array $vertices): float => $this->area($this->shape($vertices)), $this->polygons);
        asort($areas);

        return array_keys($areas);
    }

    /**
     * @return list<int>
     */
    public function overlapping(int $id): array
    {
        $shape = null;
        [$left, $right] = [$this->left[$id] + $this->tolerance, $this->right[$id] - $this->tolerance];
        [$bottom, $top] = [$this->bottom[$id] + $this->tolerance, $this->top[$id] - $this->tolerance];
        $checked = [$id => true];
        $overlapping = [];

        foreach ($this->cells($id) as $cell) {
            foreach ($this->grid[$cell] ?? [] as $other) {
                // The bounding boxes rule out nearly every candidate
                if (! isset($this->left[$other])
                    || $this->left[$other] >= $right
                    || $this->right[$other] <= $left
                    || $this->bottom[$other] >= $top
                    || $this->top[$other] <= $bottom
                    || isset($checked[$other])
                ) {
                    continue;
                }

                $checked[$other] = true;
                $shape ??= $this->shape($this->polygons[$id]);
                if ($this->overlaps($shape, $this->shape($this->polygons[$other]))) {
                    $overlapping[] = $other;
                }
            }
        }

        return $overlapping;
    }

    /**
     * @param list<int> $others
     */
    public function isCovered(int $id, array $others): bool
    {
        $shape = $this->shape($this->polygons[$id]);
        $allowance = self::SLIVER_SHARE * $this->area($shape);
        $remaining = [$shape];

        foreach ($others as $other) {
            $cover = $this->shape($this->polygons[$other]);
            $next = [];
            foreach ($remaining as $piece) {
                foreach ($this->subtract($piece, $cover) as $left) {
                    $area = $this->area($left);
                    if ($this->width($left, $area) > $this->tolerance) {
                        $next[] = $left;
                    } else {
                        $allowance -= $area;
                    }
                }
            }
            if ($next === []) {
                return $allowance >= 0;
            }
            $remaining = $next;
        }

        return false;
    }

    /**
     * Whether the vertex lies part-way along one of the polygon's edges.
     */
    public function isAlongEdge(int $vertex, int $id): bool
    {
        $vertices = $this->polygons[$id];
        if (in_array($vertex, $vertices, true)) {
            return false;
        }

        $point = $this->points[$vertex];
        $count = count($vertices);
        foreach ($vertices as $i => $from) {
            [$a, $b] = [$this->points[$from], $this->points[$vertices[($i + 1) % $count]]];
            $length = hypot($b[0] - $a[0], $b[1] - $a[1]);
            $along = (($point[0] - $a[0]) * ($b[0] - $a[0]) + ($point[1] - $a[1]) * ($b[1] - $a[1])) / $length;
            if (abs($this->distance($a, $b, $point)) <= $this->tolerance && $along > 0 && $along < $length) {
                return true;
            }
        }

        return false;
    }

    /**
     * The outline of two overlapping polygons' union, counter-clockwise: existing vertices, and where an
     * edge of each cross, [edge of $first, edge of $second, share of the way along the first edge].
     *
     * @return list<int|array{array{int, int}, array{int, int}, float}>|null null when it can't be determined
     */
    public function unionOutline(int $first, int $second): ?array
    {
        $a = $this->polygons[$first];
        $b = $this->polygons[$second];

        $outline = [];
        foreach ([[$a, $b], [$b, $a]] as [$vertices, $other]) {
            foreach ($vertices as $vertex) {
                if ($this->depth($this->points[$vertex], $this->shape($other)) <= self::ON_LINE) {
                    $outline["v{$vertex}"] = [$this->points[$vertex], $vertex];
                }
            }
        }

        foreach ($this->edges($a) as $i => [$a1, $a2]) {
            foreach ($this->edges($b) as $j => [$b1, $b2]) {
                [$p1, $p2, $q1, $q2] = [$this->points[$a1], $this->points[$a2], $this->points[$b1], $this->points[$b2]];
                [$s1, $s2] = [$this->distance($q1, $q2, $p1), $this->distance($q1, $q2, $p2)];
                [$t1, $t2] = [$this->distance($p1, $p2, $q1), $this->distance($p1, $p2, $q2)];
                if (min(abs($s1), abs($s2), abs($t1), abs($t2)) > self::ON_LINE && $s1 * $s2 < 0 && $t1 * $t2 < 0) {
                    $share = $s1 / ($s1 - $s2);
                    $point = [$p1[0] + $share * ($p2[0] - $p1[0]), $p1[1] + $share * ($p2[1] - $p1[1])];
                    $outline["x{$i}-{$j}"] = [$point, [[$a1, $a2], [$b1, $b2], $share]];
                }
            }
        }

        // Every point of the intersection sees the whole outline
        $common = $this->intersection($this->shape($a), $this->shape($b));
        if (count($common) < 3) {
            return null;
        }
        $centre = [array_sum(array_column($common, 0)) / count($common), array_sum(array_column($common, 1)) / count($common)];
        uasort($outline, fn (array $x, array $y): int => atan2($x[0][1] - $centre[1], $x[0][0] - $centre[0])
            <=> atan2($y[0][1] - $centre[1], $y[0][0] - $centre[0]));

        $expected = $this->area($this->shape($a)) + $this->area($this->shape($b)) - $this->area($common);
        if (abs($this->area(array_column($outline, 0)) - $expected) > 1e-6 * $expected + self::ON_LINE) {
            return null;
        }

        return array_column($outline, 1);
    }

    /**
     * The outline as triangles, cutting off the best-shaped ear each time.
     *
     * @param list<int> $outline
     * @return list<array{int, int, int}>|null
     */
    public function triangulate(array $outline): ?array
    {
        $triangles = [];
        while (count($outline) > 2) {
            $count = count($outline);
            $best = null;
            $bestQuality = 0.0;
            for ($i = 0; $i < $count; $i++) {
                $ear = [$outline[($i + $count - 1) % $count], $outline[$i], $outline[($i + 1) % $count]];
                $quality = $this->earQuality($ear, array_diff($outline, $ear));
                if ($quality > $bestQuality) {
                    [$best, $bestQuality] = [$i, $quality];
                }
            }
            if (is_null($best)) {
                return null;
            }
            $triangles[] = [$outline[($best + $count - 1) % $count], $outline[$best], $outline[($best + 1) % $count]];
            array_splice($outline, $best, 1);
        }

        return $triangles;
    }

    /**
     * Area over the squared longest edge, or 0 when the ear is inside out or holds another vertex.
     *
     * @param array{int, int, int} $ear
     * @param array<int, int> $others
     */
    private function earQuality(array $ear, array $others): float
    {
        $shape = $this->shape($ear);
        $area = $this->area($shape);
        if ($area <= 0) {
            return 0.0;
        }
        foreach ($others as $vertex) {
            if ($this->depth($this->points[$vertex], $shape) >= -self::ON_LINE) {
                return 0.0;
            }
        }

        return $area / $this->longestEdge($shape) ** 2;
    }

    /**
     * @param list<array{float, float}> $a
     * @param list<array{float, float}> $b
     */
    private function overlaps(array $a, array $b): bool
    {
        foreach ([[$a, $b], [$b, $a]] as [$shape, $other]) {
            $count = count($shape);
            for ($i = 0; $i < $count; $i++) {
                [$fromX, $fromY] = $shape[$i];
                [$toX, $toY] = $shape[($i + 1) % $count];
                [$dx, $dy] = [$toX - $fromX, $toY - $fromY];
                $threshold = $this->tolerance * sqrt($dx * $dx + $dy * $dy);
                $separates = true;
                foreach ($other as [$x, $y]) {
                    if ($dx * ($y - $fromY) - $dy * ($x - $fromX) > $threshold) {
                        $separates = false;
                        break;
                    }
                }
                if ($separates) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * The convex pieces of $piece outside the convex $cover.
     *
     * @param list<array{float, float}> $piece
     * @param list<array{float, float}> $cover
     * @return list<list<array{float, float}>>
     */
    private function subtract(array $piece, array $cover): array
    {
        if (! $this->overlaps($piece, $cover)) {
            return [$piece];
        }

        $outside = [];
        $count = count($cover);
        for ($i = 0; $i < $count && count($piece) > 2; $i++) {
            [$from, $to] = [$cover[$i], $cover[($i + 1) % $count]];
            $left = $this->clip($piece, $to, $from);
            if (count($left) > 2) {
                $outside[] = $left;
            }
            $piece = $this->clip($piece, $from, $to);
        }

        return $outside;
    }

    /**
     * @param list<array{float, float}> $a
     * @param list<array{float, float}> $b
     * @return list<array{float, float}>
     */
    private function intersection(array $a, array $b): array
    {
        $count = count($b);
        for ($i = 0; $i < $count; $i++) {
            $a = $this->clip($a, $b[$i], $b[($i + 1) % $count]);
        }

        return $a;
    }

    /**
     * The part of the convex shape on the left of the line.
     *
     * @param list<array{float, float}> $shape
     * @param array{float, float} $from
     * @param array{float, float} $to
     * @return list<array{float, float}>
     */
    private function clip(array $shape, array $from, array $to): array
    {
        $result = [];
        $count = count($shape);
        for ($i = 0; $i < $count; $i++) {
            [$p, $q] = [$shape[$i], $shape[($i + 1) % $count]];
            [$dp, $dq] = [$this->distance($from, $to, $p), $this->distance($from, $to, $q)];
            if ($dp >= 0) {
                $result[] = $p;
            }
            if ($dp * $dq < 0) {
                $share = $dp / ($dp - $dq);
                $result[] = [$p[0] + $share * ($q[0] - $p[0]), $p[1] + $share * ($q[1] - $p[1])];
            }
        }

        return $result;
    }

    /**
     * How far inside the convex shape the point is, negative outside.
     *
     * @param array{float, float} $point
     * @param list<array{float, float}> $shape
     */
    private function depth(array $point, array $shape): float
    {
        $depth = INF;
        $count = count($shape);
        for ($i = 0; $i < $count; $i++) {
            $depth = min($depth, $this->distance($shape[$i], $shape[($i + 1) % $count], $point));
        }

        return $depth;
    }

    /**
     * Distance of the point from the line, positive on its left.
     *
     * @param array{float, float} $from
     * @param array{float, float} $to
     * @param array{float, float} $point
     */
    private function distance(array $from, array $to, array $point): float
    {
        [$dx, $dy] = [$to[0] - $from[0], $to[1] - $from[1]];

        return ($dx * ($point[1] - $from[1]) - $dy * ($point[0] - $from[0])) / sqrt($dx * $dx + $dy * $dy);
    }

    /**
     * @param list<array{float, float}> $shape
     */
    private function area(array $shape): float
    {
        $area = 0.0;
        $count = count($shape);
        for ($i = 0; $i < $count; $i++) {
            [$p, $q] = [$shape[$i], $shape[($i + 1) % $count]];
            $area += $p[0] * $q[1] - $p[1] * $q[0];
        }

        return $area / 2;
    }

    /**
     * @param list<array{float, float}> $shape
     */
    private function width(array $shape, float $area): float
    {
        $longest = $this->longestEdge($shape);

        return $longest > 0 ? 2 * $area / $longest : 0.0;
    }

    /**
     * @param list<array{float, float}> $shape
     */
    private function longestEdge(array $shape): float
    {
        $longest = 0.0;
        $count = count($shape);
        for ($i = 0; $i < $count; $i++) {
            [$p, $q] = [$shape[$i], $shape[($i + 1) % $count]];
            $longest = max($longest, hypot($q[0] - $p[0], $q[1] - $p[1]));
        }

        return $longest;
    }

    /**
     * @param list<int> $vertices
     * @return list<array{int, int}>
     */
    private function edges(array $vertices): array
    {
        $count = count($vertices);

        return array_map(fn (int $i): array => [$vertices[$i], $vertices[($i + 1) % $count]], range(0, $count - 1));
    }

    /**
     * @param list<int> $vertices
     * @return list<array{float, float}>
     */
    private function shape(array $vertices): array
    {
        return array_map(fn (int $vertex): array => $this->points[$vertex], $vertices);
    }

    /**
     * @return list<int>
     */
    private function cells(int $id): array
    {
        [$lastColumn, $lastRow] = [$this->column($this->right[$id]), $this->row($this->top[$id])];

        $cells = [];
        for ($i = $this->column($this->left[$id]); $i <= $lastColumn; $i++) {
            for ($j = $this->row($this->bottom[$id]); $j <= $lastRow; $j++) {
                $cells[] = $i * $this->columns + $j;
            }
        }

        return $cells;
    }

    private function column(float $x): int
    {
        return max(0, min($this->columns - 1, (int) (($x - $this->minX) / $this->cellWidth)));
    }

    private function row(float $y): int
    {
        return max(0, min($this->columns - 1, (int) (($y - $this->minY) / $this->cellHeight)));
    }
}
