<?php

namespace App\Services\LDraw;

use App\Services\Check\Enums\QuadShape;
use App\Services\VectorMath;
use RuntimeException;

/**
 * One flat, single-colour area of polygons as a 2D triangle mesh, re-optimised without adding vertices:
 * constrained Delaunay edge flips, removal of unpinned interior and straight-boundary vertices by edge
 * collapse, then greedy pairing of triangles into quads.
 *
 * Vertices are local ids into the given point lists and every polygon is counter-clockwise in 2D, so
 * the output keeps the input's winding. The area's outline edges are never flipped.
 */
class PlanarMesh
{
    /** The smallest corner angle, in degrees, a new triangle or quad may have */
    private const MIN_ANGLE = 0.1;

    /** Flip only when the opposite angles exceed 180° by more than this (radians), so flipping ends */
    private const FLIP_EPSILON = 1e-9;

    /** How much better, in degrees, the worst polygon must get when the polygon count is unchanged */
    private const QUALITY_EPSILON = 1e-6;

    private int $vertexCount;

    /** @var array<int, array{int, int, int}> */
    private array $triangles = [];

    /** @var array<int, int> directed edge key => triangle */
    private array $edges = [];

    /** @var array<int, array<int, true>> vertex => its triangles */
    private array $vertexTriangles = [];

    private int $nextTriangle = 0;

    /**
     * @param list<array{float, float}> $points
     * @param list<array{float, float, float}> $points3d
     * @param list<list<int>> $polygons
     * @param array<int, true> $pinned vertices other geometry uses
     * @param bool $keepOutline keep every outline vertex, as geometry in subfiles may use it
     */
    public function __construct(
        private readonly array $points,
        private readonly array $points3d,
        private readonly array $polygons,
        private readonly array $pinned,
        private readonly bool $keepOutline,
        private readonly float $planeDistance,
        private readonly float $coplanarAngle,
        private readonly VectorMath $vector,
    ) {
        $this->vertexCount = count($points);
    }

    /**
     * The optimised polygons, or null when the area should keep its original lines: the result is not
     * an improvement, or the mesh or result failed a consistency check.
     *
     * @return list<list<int>>|null
     */
    public function optimized(): ?array
    {
        try {
            foreach ($this->polygons as $polygon) {
                $this->addTriangle($polygon[0], $polygon[1], $polygon[2]);
                if (count($polygon) === 4) {
                    $this->addTriangle($polygon[0], $polygon[2], $polygon[3]);
                }
            }

            $boundary = $this->boundaryEdges();
            $this->legalize($this->interiorEdges());
            $this->removeVertices();
            $result = $this->pairIntoQuads();
        } catch (RuntimeException) {
            return null;
        }

        return $this->isValid($result, $boundary) && $this->isImprovement($result) ? $result : null;
    }

    /**
     * Flips each interior edge whose opposite angles sum to over 180°, then the edges around each flip,
     * until the triangulation is constrained Delaunay: it has the largest smallest angle possible.
     *
     * @param list<array{int, int}> $stack
     */
    private function legalize(array $stack): void
    {
        $limit = 50 * (count($this->edges) + count($stack)) + 100;

        while ($stack !== []) {
            if (--$limit < 0) {
                throw new RuntimeException('Edge flipping did not settle');
            }

            [$a, $b] = array_pop($stack);
            $t1 = $this->edges[$this->key($a, $b)] ?? null;
            $t2 = $this->edges[$this->key($b, $a)] ?? null;
            if (is_null($t1) || is_null($t2)) {
                continue;
            }

            $c = $this->after($t1, $b);
            $d = $this->after($t2, $a);

            if ($this->angle($a, $c, $b) + $this->angle($b, $d, $a) <= M_PI + self::FLIP_EPSILON
                || $this->orientation($a, $d, $c) <= 0
                || $this->orientation($d, $b, $c) <= 0
            ) {
                continue;
            }

            $this->removeTriangle($t1);
            $this->removeTriangle($t2);
            $this->addTriangle($a, $d, $c);
            $this->addTriangle($d, $b, $c);
            array_push($stack, [$a, $d], [$d, $b], [$b, $c], [$c, $a]);
        }
    }

    /**
     * Collapses each unpinned vertex that can go into a neighbour without folding a triangle, until none can.
     */
    private function removeVertices(): void
    {
        do {
            $removed = false;
            foreach (array_keys($this->vertexTriangles) as $vertex) {
                // A collapse removes its vertex from the mesh, which may be one still to come in this pass
                if (! isset($this->pinned[$vertex]) && array_key_exists($vertex, $this->vertexTriangles) && $this->collapse($vertex)) {
                    $removed = true;
                }
            }
        } while ($removed);
    }

    private function collapse(int $vertex): bool
    {
        $best = null;
        $bestQuality = -1.0;

        foreach ($this->collapseTargets($vertex) as $target) {
            $collapse = $this->collapseInto($vertex, $target);
            if (is_null($collapse)) {
                continue;
            }

            $quality = min(array_map(fn (array $triangle): float => $this->minAngle(...$triangle), $collapse['added']));
            if ($quality > $bestQuality) {
                $best = $collapse;
                $bestQuality = $quality;
            }
        }

        if (is_null($best)) {
            return false;
        }

        foreach ($best['removed'] as $triangle) {
            $this->removeTriangle($triangle);
        }

        $edges = [];
        foreach ($best['added'] as [$a, $b, $c]) {
            $this->addTriangle($a, $b, $c);
            array_push($edges, [$a, $b], [$b, $c], [$c, $a]);
        }
        $this->legalize($edges);

        return true;
    }

    /**
     * Every neighbour of an interior vertex. For a boundary vertex in a straight run of the outline,
     * its two neighbours along the outline, unless the outline is kept. Otherwise none.
     *
     * @return list<int>
     */
    private function collapseTargets(int $vertex): array
    {
        $out = [];
        $in = [];
        foreach (array_keys($this->vertexTriangles[$vertex]) as $triangle) {
            $next = $this->after($triangle, $vertex);
            $previous = $this->after($triangle, $next);
            if (! isset($this->edges[$this->key($next, $vertex)])) {
                $out[] = $next;
            }
            if (! isset($this->edges[$this->key($vertex, $previous)])) {
                $in[] = $previous;
            }
        }

        if ($out === [] && $in === []) {
            return $this->neighbours($vertex);
        }

        if (! $this->keepOutline && count($out) === 1 && count($in) === 1 && $out[0] !== $in[0] && $this->isBetween($in[0], $vertex, $out[0])) {
            return [$in[0], $out[0]];
        }

        return [];
    }

    /**
     * The triangles that moving $vertex onto $target removes and adds, or null if the move would fold,
     * flatten or overlap a triangle.
     *
     * @return array{removed: list<int>, added: non-empty-list<array{int, int, int}>}|null
     */
    private function collapseInto(int $vertex, int $target): ?array
    {
        $removed = [];
        $added = [];
        $opposite = [];

        foreach (array_keys($this->vertexTriangles[$vertex]) as $triangle) {
            $removed[] = $triangle;
            $corners = $this->triangles[$triangle];

            if (in_array($target, $corners, true)) {
                $opposite[] = array_values(array_diff($corners, [$vertex, $target]))[0];
                continue;
            }

            $moved = array_map(fn (int $corner): int => $corner === $vertex ? $target : $corner, $corners);
            if ($this->orientation(...$moved) <= 0 || $this->minAngle(...$moved) < self::MIN_ANGLE) {
                return null;
            }
            $added[] = $moved;
        }

        // Link condition: the two vertices may only share the neighbours across their common edge
        $shared = array_values(array_intersect($this->neighbours($vertex), $this->neighbours($target)));
        sort($shared);
        sort($opposite);

        return $added === [] || $shared !== $opposite ? null : ['removed' => $removed, 'added' => $added];
    }

    /**
     * Pairs triangles across interior edges into convex quads, best-shaped first, and returns them with
     * the triangles left over.
     *
     * @return list<list<int>>
     */
    private function pairIntoQuads(): array
    {
        $candidates = [];
        foreach ($this->edges as $key => $t1) {
            $a = intdiv($key, $this->vertexCount);
            $b = $key % $this->vertexCount;
            $t2 = $a < $b ? ($this->edges[$this->key($b, $a)] ?? null) : null;
            if (is_null($t2)) {
                continue;
            }

            $quad = [$a, $this->after($t2, $a), $b, $this->after($t1, $b)];
            if ($this->isValidQuad($quad)) {
                $candidates[] = [$this->quality($quad), $t1, $t2, $quad];
            }
        }

        usort($candidates, fn (array $x, array $y): int => $y[0] <=> $x[0]);

        $used = [];
        $polygons = [];
        foreach ($candidates as [, $t1, $t2, $quad]) {
            if (! isset($used[$t1]) && ! isset($used[$t2])) {
                $used[$t1] = $used[$t2] = true;
                $polygons[] = $quad;
            }
        }

        foreach ($this->triangles as $triangle => $corners) {
            if (! isset($used[$triangle])) {
                $polygons[] = $corners;
            }
        }

        return $polygons;
    }

    /**
     * @param list<int> $quad
     */
    private function isValidQuad(array $quad): bool
    {
        for ($i = 0; $i < 4; $i++) {
            [$previous, $corner, $next] = [$quad[($i + 3) % 4], $quad[$i], $quad[($i + 1) % 4]];
            $angle = rad2deg($this->angle($next, $corner, $previous));
            if ($this->orientation($previous, $corner, $next) <= 0 || $angle < self::MIN_ANGLE || $angle > 180 - self::MIN_ANGLE) {
                return false;
            }
        }

        $points = $this->points3d($quad);

        return $this->vector->quadShape($points) === QuadShape::Convex
            && $this->vector->hasColinearPoints($points) === false
            && $this->vector->getMaxCoplanarAngle($points) < $this->coplanarAngle;
    }

    /**
     * The result is valid when every polygon is counter-clockwise and passes the line checks, no edge is
     * used twice, and its outline is the original outline less the removed straight-boundary vertices.
     *
     * @param list<list<int>> $polygons
     * @param array<int, list<int>> $boundary the original outline, vertex => next vertices
     */
    private function isValid(array $polygons, array $boundary): bool
    {
        $edges = [];
        $alive = [];
        foreach ($polygons as $polygon) {
            $count = count($polygon);
            if ($count === 3 && ($this->orientation(...$polygon) <= 0 || $this->vector->hasColinearPoints($this->points3d($polygon)) !== false)) {
                return false;
            }
            foreach ($polygon as $i => $vertex) {
                $key = $this->key($vertex, $polygon[($i + 1) % $count]);
                if (isset($edges[$key])) {
                    return false;
                }
                $edges[$key] = true;
                $alive[$vertex] = true;
            }
        }

        $outline = [];
        foreach (array_keys($edges) as $key) {
            [$a, $b] = [intdiv($key, $this->vertexCount), $key % $this->vertexCount];
            if (! isset($edges[$this->key($b, $a)])) {
                $outline[] = $key;
            }
        }

        $expected = [];
        foreach ($boundary as $a => $nextVertices) {
            if (! isset($alive[$a])) {
                continue;
            }
            foreach ($nextVertices as $b) {
                // Removed outline vertices had exactly one way on
                for ($steps = 0; ! isset($alive[$b]); $steps++) {
                    if (count($boundary[$b] ?? []) !== 1 || $steps > $this->vertexCount) {
                        return false;
                    }
                    $b = $boundary[$b][0];
                }
                $expected[] = $this->key($a, $b);
            }
        }

        sort($outline);
        sort($expected);

        return $outline === $expected;
    }

    /**
     * @param list<list<int>> $polygons
     */
    private function isImprovement(array $polygons): bool
    {
        if (count($polygons) !== count($this->polygons)) {
            return count($polygons) < count($this->polygons);
        }

        $quality = fn (array $list): float => min(array_map(fn (array $polygon): float => $this->quality($polygon), $list));

        return $quality($polygons) > $quality($this->polygons) + self::QUALITY_EPSILON;
    }

    /**
     * The smallest corner angle, in degrees, of the polygon's triangles. A quad counts the triangles of
     * both diagonals, so a long, thin quad scores low even though its corners are right angles.
     *
     * @param list<int> $polygon
     */
    private function quality(array $polygon): float
    {
        if (count($polygon) === 3) {
            return $this->minAngle(...$polygon);
        }

        [$a, $b, $c, $d] = $polygon;

        return min($this->minAngle($a, $b, $c), $this->minAngle($a, $c, $d), $this->minAngle($a, $b, $d), $this->minAngle($b, $c, $d));
    }

    /**
     * The original outline as vertex => the vertices it leads to (more than one where it pinches).
     *
     * @return array<int, list<int>>
     */
    private function boundaryEdges(): array
    {
        $boundary = [];
        foreach (array_keys($this->edges) as $key) {
            [$a, $b] = [intdiv($key, $this->vertexCount), $key % $this->vertexCount];
            if (! isset($this->edges[$this->key($b, $a)])) {
                $boundary[$a][] = $b;
            }
        }

        return $boundary;
    }

    /**
     * @return list<array{int, int}>
     */
    private function interiorEdges(): array
    {
        $edges = [];
        foreach (array_keys($this->edges) as $key) {
            [$a, $b] = [intdiv($key, $this->vertexCount), $key % $this->vertexCount];
            if ($a < $b && isset($this->edges[$this->key($b, $a)])) {
                $edges[] = [$a, $b];
            }
        }

        return $edges;
    }

    /**
     * @return list<int>
     */
    private function neighbours(int $vertex): array
    {
        $neighbours = [];
        foreach (array_keys($this->vertexTriangles[$vertex]) as $triangle) {
            foreach ($this->triangles[$triangle] as $corner) {
                if ($corner !== $vertex) {
                    $neighbours[$corner] = $corner;
                }
            }
        }

        return array_values($neighbours);
    }

    /**
     * Whether $vertex lies on the segment between its outline neighbours, within the plane distance.
     */
    private function isBetween(int $previous, int $vertex, int $next): bool
    {
        [$p, $v, $n] = [$this->points3d[$previous], $this->points3d[$vertex], $this->points3d[$next]];
        $line = [$n[0] - $p[0], $n[1] - $p[1], $n[2] - $p[2]];
        $offset = [$v[0] - $p[0], $v[1] - $p[1], $v[2] - $p[2]];
        $length = $line[0] ** 2 + $line[1] ** 2 + $line[2] ** 2;
        $t = ($offset[0] * $line[0] + $offset[1] * $line[1] + $offset[2] * $line[2]) / $length;

        if ($t <= 0 || $t >= 1) {
            return false;
        }

        $distance = sqrt(
            ($offset[0] - $t * $line[0]) ** 2 + ($offset[1] - $t * $line[1]) ** 2 + ($offset[2] - $t * $line[2]) ** 2
        );

        return $distance <= $this->planeDistance;
    }

    private function addTriangle(int $a, int $b, int $c): void
    {
        foreach ([[$a, $b], [$b, $c], [$c, $a]] as [$from, $to]) {
            if (isset($this->edges[$this->key($from, $to)])) {
                throw new RuntimeException('Edge used twice in one direction');
            }
        }

        $triangle = $this->nextTriangle++;
        $this->triangles[$triangle] = [$a, $b, $c];
        foreach ([[$a, $b], [$b, $c], [$c, $a]] as [$from, $to]) {
            $this->edges[$this->key($from, $to)] = $triangle;
            $this->vertexTriangles[$from][$triangle] = true;
        }
    }

    private function removeTriangle(int $triangle): void
    {
        [$a, $b, $c] = $this->triangles[$triangle];
        foreach ([[$a, $b], [$b, $c], [$c, $a]] as [$from, $to]) {
            unset($this->edges[$this->key($from, $to)], $this->vertexTriangles[$from][$triangle]);
            if ($this->vertexTriangles[$from] === []) {
                unset($this->vertexTriangles[$from]);
            }
        }
        unset($this->triangles[$triangle]);
    }

    /**
     * The corner after $vertex in the triangle's counter-clockwise order.
     */
    private function after(int $triangle, int $vertex): int
    {
        $corners = $this->triangles[$triangle];

        return $corners[(array_search($vertex, $corners, true) + 1) % 3];
    }

    private function key(int $from, int $to): int
    {
        return $from * $this->vertexCount + $to;
    }

    /**
     * Twice the signed area of the 2D triangle, positive when counter-clockwise.
     */
    private function orientation(int $a, int $b, int $c): float
    {
        [$ax, $ay] = $this->points[$a];
        [$bx, $by] = $this->points[$b];
        [$cx, $cy] = $this->points[$c];

        return ($bx - $ax) * ($cy - $ay) - ($by - $ay) * ($cx - $ax);
    }

    /**
     * The 2D angle at $apex, in radians.
     */
    private function angle(int $a, int $apex, int $b): float
    {
        [$px, $py] = $this->points[$apex];
        [$ux, $uy] = [$this->points[$a][0] - $px, $this->points[$a][1] - $py];
        [$vx, $vy] = [$this->points[$b][0] - $px, $this->points[$b][1] - $py];

        return atan2(abs($ux * $vy - $uy * $vx), $ux * $vx + $uy * $vy);
    }

    /**
     * The triangle's smallest 2D corner angle, in degrees.
     */
    private function minAngle(int $a, int $b, int $c): float
    {
        return rad2deg(min($this->angle($c, $a, $b), $this->angle($a, $b, $c), $this->angle($b, $c, $a)));
    }

    /**
     * @param list<int> $polygon
     * @return list<array{float, float, float}>
     */
    private function points3d(array $polygon): array
    {
        return array_map(fn (int $vertex): array => $this->points3d[$vertex], $polygon);
    }
}
