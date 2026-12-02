<?php

namespace App\Services\LDraw;

use App\Services\Check\Enums\QuadShape;
use App\Services\Parser\ImprovedParser;
use App\Services\VectorMath;

/**
 * Re-optimises the triangles and quads of each flat, single-colour area of an LDraw file into fewer,
 * better-shaped polygons, keeping every vertex other lines touch so no T-junctions appear.
 *
 * An area is the type 3 and 4 lines joined by shared edges with the same colour, clip state, texmap
 * fallback section (so fallback geometry stays between its FALLBACK and END) and winding,
 * all within the plane distance and coplanar angle of the area's first polygon. Areas are found by
 * geometry, so line order doesn't matter: an area's new polygons go at its first line and its other
 * lines are dropped. Every coordinate keeps its original text.
 *
 * First, polygons that others of the same colour, context, plane and facing fully cover are dropped, and
 * pairs that overlap in part are united. Only a union adds vertices, where the pair's outlines cross.
 *
 * Not optimised, and their vertices pinned: textured geometry (texmap START to FALLBACK or END, NEXT,
 * and "0 !:" lines), colour 24, and lines the checker would reject. Type 2 and 5 lines pin their
 * vertices, and an edge line on a shared edge splits the area there. Subfile geometry is not resolved; in a
 * file that references any, areas keep all their outline vertices in case a subfile uses them.
 */
class PolygonOptimizer
{
    private float $planeDistance;
    private float $coplanarAngle;

    /** @var array<string, int> coordinate values => vertex */
    private array $vertexIds = [];

    /** @var list<float> */
    private array $xs = [];

    /** @var list<float> */
    private array $ys = [];

    /** @var list<float> */
    private array $zs = [];

    /** @var list<string> each vertex's coordinates as first written */
    private array $vertexText = [];

    /** @var array<int, true> */
    private array $pinned = [];

    /** @var array<int, true> undirected edge keys of type 2 and 5 lines */
    private array $lockedEdges = [];

    /** @var array<int, int> */
    private array $polygonLine = [];

    /** @var array<int, string> */
    private array $polygonColour = [];

    /** @var array<int, int> clip state and texmap fallback section: polygons only share an area within one */
    private array $polygonContext = [];

    /** @var array<int, list<int>> */
    private array $polygonVertices = [];

    private int $nextPolygon = 0;

    private bool $hasSubfiles = false;

    /** @var array<int, true> polygons that replaced a pair that overlapped */
    private array $united = [];

    public function __construct(
        protected VectorMath $vector,
    ) {
        $this->planeDistance = (float) config('ldraw.optimize.plane_distance');
        $this->coplanarAngle = (float) config('ldraw.check.coplanar_angle_warning');
    }

    /**
     * The file with its flat areas re-optimised, as parser-normalized text with DOS line endings.
     */
    public function optimize(string $contents): string
    {
        $lines = explode("\n", ImprovedParser::normalize($contents));
        $this->index($lines);

        $replacements = $this->removeOverlaps();
        foreach ($this->areas() as $area) {
            $polygons = $this->optimizeArea($area);
            if (is_null($polygons)) {
                continue;
            }

            $lineNumbers = array_map(fn (int $polygon): int => $this->polygonLine[$polygon], $area);
            foreach ($area as $polygon) {
                $replacements[$this->polygonLine[$polygon]] ??= [];
                unset($this->united[$polygon]);
            }
            array_push($replacements[min($lineNumbers)], ...$polygons);
        }

        foreach (array_keys($this->united) as $polygon) {
            $replacements[$this->polygonLine[$polygon]][] = $this->polygonText(
                $this->polygonColour[$polygon],
                $this->polygonVertices[$polygon],
            );
        }

        $this->reset();

        $output = [];
        foreach ($lines as $lineNumber => $line) {
            array_push($output, ...($replacements[$lineNumber] ?? [$line]));
        }

        return ImprovedParser::dosLineEndings(implode("\n", $output)) . "\r\n";
    }

    /**
     * @param list<string> $lines
     */
    private function index(array $lines): void
    {
        $this->reset();
        $inTexmap = false;
        $texmapNext = false;
        $noClip = false;
        $texmapBlocks = 0;
        $fallbackSection = 0;

        foreach ($lines as $lineNumber => $line) {
            $tokens = explode(' ', $line);
            $isTexmapLine = $inTexmap || $texmapNext;
            $texmapNext = false;

            if ($tokens[0] === '0') {
                $command = strtoupper(implode(' ', array_slice($tokens, 1, 2)));
                match (true) {
                    $command === '!TEXMAP START' => [$inTexmap, $texmapBlocks] = [true, $texmapBlocks + 1],
                    $command === '!TEXMAP NEXT' => $texmapNext = true,
                    $command === '!TEXMAP FALLBACK' => [$inTexmap, $fallbackSection] = [false, $texmapBlocks],
                    $command === '!TEXMAP END' => [$inTexmap, $fallbackSection] = [false, 0],
                    $command === 'BFC NOCLIP' => $noClip = true,
                    str_starts_with($command, 'BFC CLIP') => $noClip = false,
                    default => null,
                };

                if (($tokens[1] ?? null) === '!:') {
                    $this->indexGeometry(array_slice($tokens, 2), $lineNumber, 0, false);
                }

                continue;
            }

            $this->indexGeometry($tokens, $lineNumber, 2 * $fallbackSection + (int) $noClip, ! $isTexmapLine);
        }
    }

    /**
     * @param list<string> $tokens
     */
    private function indexGeometry(array $tokens, int $lineNumber, int $context, bool $canOptimize): void
    {
        if ($tokens[0] === '1') {
            $this->hasSubfiles = true;
        }

        $vertexCount = match ($tokens[0]) {
            '2' => 2,
            '3' => 3,
            '4', '5' => 4,
            default => 0,
        };

        if ($vertexCount === 0 || count($tokens) !== 2 + 3 * $vertexCount) {
            return;
        }

        $coordinates = array_slice($tokens, 2);
        foreach ($coordinates as $coordinate) {
            if (! is_numeric($coordinate)) {
                return;
            }
        }

        $vertices = array_map(
            fn (int $vertex): int => $this->vertexId(array_slice($coordinates, 3 * $vertex, 3)),
            range(0, $vertexCount - 1),
        );

        if (in_array($tokens[0], ['2', '5'], true)) {
            $this->lockedEdges[$this->edgeKey($vertices[0], $vertices[1])] = true;
        }

        if ($canOptimize && in_array($tokens[0], ['3', '4'], true) && $tokens[1] !== '24' && $this->isValidPolygon($vertices)) {
            $polygon = $this->nextPolygon++;
            $this->polygonLine[$polygon] = $lineNumber;
            $this->polygonColour[$polygon] = $tokens[1];
            $this->polygonContext[$polygon] = $context;
            $this->polygonVertices[$polygon] = $vertices;

            return;
        }

        foreach ($vertices as $vertex) {
            $this->pinned[$vertex] = true;
        }
    }

    /**
     * Drops the polygons others of the same colour and plane fully cover, then unites pairs that overlap
     * in part.
     *
     * @return array<int, list<string>> the dropped and united polygons' lines, each with no replacement yet
     */
    private function removeOverlaps(): array
    {
        $surfaces = $this->surfaces();
        $usedBySurface = [];
        $shared = $this->pinned;
        foreach ($surfaces as $index => $surface) {
            foreach ($surface as $polygon) {
                foreach ($this->polygonVertices[$polygon] as $vertex) {
                    if (($usedBySurface[$vertex] ??= $index) !== $index) {
                        $shared[$vertex] = true;
                    }
                }
            }
        }
        unset($usedBySurface);

        $replacements = [];
        $partial = [];
        foreach ($surfaces as $index => $surface) {
            if (count($surface) < 2) {
                continue;
            }

            $overlaps = $this->planarOverlaps($surface);
            foreach ($overlaps->smallestFirst() as $polygon) {
                $others = $overlaps->overlapping($polygon);
                if ($others === []) {
                    continue;
                }
                if ($overlaps->isCovered($polygon, $others) && ! $this->sealsSeam($polygon, $others, $overlaps, $shared)) {
                    $overlaps->remove($polygon);
                    $replacements[$this->polygonLine[$polygon]] = [];
                    $this->removePolygon($polygon);
                } else {
                    $partial[$index][] = $polygon;
                }
            }
        }

        if ($partial === []) {
            return $replacements;
        }

        $edgeUses = [];
        foreach (array_keys($this->polygonVertices) as $polygon) {
            $this->countEdges($polygon, 1, $edgeUses);
        }
        foreach ($partial as $index => $queue) {
            $surface = array_values(array_filter($surfaces[$index], fn (int $polygon): bool => isset($this->polygonVertices[$polygon])));
            $this->uniteOverlaps($surface, $queue, $shared, $edgeUses, $replacements);
        }

        return $replacements;
    }

    /**
     * Whether other geometry has a vertex of the covered polygon part-way along a covering polygon's edge,
     * where dropping the covered polygon would expose a T-junction.
     *
     * @param list<int> $others
     * @param array<int, true> $shared
     */
    private function sealsSeam(int $polygon, array $others, PlanarOverlaps $overlaps, array $shared): bool
    {
        foreach ($this->polygonVertices[$polygon] as $vertex) {
            foreach (isset($shared[$vertex]) ? $others : [] as $other) {
                if ($overlaps->isAlongEdge($vertex, $other)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Replaces each pair that overlaps in part with their union. A pair stays when anything else uses a
     * crossing edge, or other geometry a vertex the union would drop: either would leave a T-junction.
     *
     * @param list<int> $surface
     * @param list<int> $queue
     * @param array<int, true> $shared vertices other geometry uses
     * @param array<int, int> $edgeUses
     * @param array<int, list<string>> $replacements
     */
    private function uniteOverlaps(array $surface, array $queue, array $shared, array &$edgeUses, array &$replacements): void
    {
        $overlaps = $this->planarOverlaps($surface);
        [$normal, $origin] = $this->plane($surface[0]);
        [$u, $w] = $this->basis($normal);
        // Each union removes an overlap but its pieces may overlap others, so the work is bounded
        $limit = 10 * count($queue) + 100;

        while ($queue !== [] && --$limit > 0) {
            $first = array_pop($queue);
            foreach (isset($this->polygonVertices[$first]) ? $overlaps->overlapping($first) : [] as $second) {
                $outline = $overlaps->unionOutline($first, $second);
                if (is_null($outline)
                    || ! $this->canCross($outline, $edgeUses)
                    || $this->dropsShared([...$this->polygonVertices[$first], ...$this->polygonVertices[$second]], $outline, $shared)
                ) {
                    continue;
                }

                $vertices = array_map(function (int|array $point) use ($overlaps, $origin, $u, $w): int {
                    if (is_int($point)) {
                        return $point;
                    }
                    $vertex = $this->crossingVertex($point);
                    $overlaps->addPoint($vertex, $this->project($vertex, $origin, $u, $w));

                    return $vertex;
                }, $outline);
                $triangles = count(array_unique($vertices)) === count($vertices) ? $overlaps->triangulate($vertices) : null;
                if (is_null($triangles) || ! array_all($triangles, fn (array $triangle): bool => $this->isValidPolygon($triangle))) {
                    continue;
                }

                $line = min($this->polygonLine[$first], $this->polygonLine[$second]);
                $colour = $this->polygonColour[$first];
                $context = $this->polygonContext[$first];
                foreach ([$first, $second] as $polygon) {
                    $overlaps->remove($polygon);
                    $replacements[$this->polygonLine[$polygon]] = [];
                    $this->countEdges($polygon, -1, $edgeUses);
                    $this->removePolygon($polygon);
                }
                foreach ($triangles as $triangle) {
                    $polygon = $this->nextPolygon++;
                    $this->polygonLine[$polygon] = $line;
                    $this->polygonColour[$polygon] = $colour;
                    $this->polygonContext[$polygon] = $context;
                    $this->polygonVertices[$polygon] = $triangle;
                    $this->united[$polygon] = true;
                    $this->countEdges($polygon, 1, $edgeUses);
                    $overlaps->add($polygon, $triangle);
                    $queue[] = $polygon;
                }

                break;
            }
        }
    }

    /**
     * @param list<int|array{array{int, int}, array{int, int}, float}> $outline
     * @param array<int, int> $edgeUses
     */
    private function canCross(array $outline, array $edgeUses): bool
    {
        foreach ($outline as $point) {
            foreach (is_int($point) ? [] : [$point[0], $point[1]] as [$a, $b]) {
                $key = $this->edgeKey($a, $b);
                if ($edgeUses[$key] !== 1
                    || isset($this->lockedEdges[$key])
                    || (isset($this->pinned[$a]) && isset($this->pinned[$b]))
                ) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * @param list<int> $vertices
     * @param list<int|array{array{int, int}, array{int, int}, float}> $outline
     * @param array<int, true> $shared
     */
    private function dropsShared(array $vertices, array $outline, array $shared): bool
    {
        return array_any(
            $vertices,
            fn (int $vertex): bool => isset($shared[$vertex]) && ! in_array($vertex, $outline, true),
        );
    }

    /**
     * The vertex, to 5 decimal places, where two edges cross.
     *
     * @param array{array{int, int}, array{int, int}, float} $crossing
     */
    private function crossingVertex(array $crossing): int
    {
        [[$a, $b], , $share] = $crossing;
        [$from, $to] = [$this->point($a), $this->point($b)];

        return $this->vertexId(array_map(function (int $axis) use ($from, $to, $share): string {
            $number = number_format($from[$axis] + $share * ($to[$axis] - $from[$axis]), 5, '.', '');
            $number = rtrim(rtrim($number, '0'), '.');

            return $number === '-0' ? '0' : $number;
        }, [0, 1, 2]));
    }

    /**
     * @param array<int, int> $edgeUses
     */
    private function countEdges(int $polygon, int $change, array &$edgeUses): void
    {
        foreach ($this->directedEdges($polygon) as [$a, $b]) {
            $key = $this->edgeKey($a, $b);
            $edgeUses[$key] = ($edgeUses[$key] ?? 0) + $change;
        }
    }

    private function removePolygon(int $polygon): void
    {
        unset(
            $this->polygonLine[$polygon],
            $this->polygonColour[$polygon],
            $this->polygonContext[$polygon],
            $this->polygonVertices[$polygon],
            $this->united[$polygon],
        );
    }

    /**
     * The polygons of one colour, context and facing in one plane, whether or not they touch.
     *
     * @return list<list<int>>
     */
    private function surfaces(): array
    {
        $buckets = [];
        foreach (array_keys($this->polygonVertices) as $polygon) {
            [$normal, $origin] = $this->plane($polygon);
            $key = implode(' ', [
                $this->polygonColour[$polygon],
                $this->polygonContext[$polygon],
                ...array_map(fn (float $value): float => $this->unsignedZero(round($value, 3)), $normal),
                $this->unsignedZero(round($this->dot($normal, $origin), 2)),
            ]);
            $buckets[$key][] = $polygon;
        }

        $surfaces = [];
        foreach ($buckets as $key => $bucket) {
            unset($buckets[$key]);
            while ($bucket !== []) {
                $seed = $bucket[0];
                [$normal, $origin] = $this->plane($seed);
                $surface = [$seed];
                $rest = [];
                foreach (array_slice($bucket, 1) as $polygon) {
                    if ($this->fitsPlane($polygon, $normal, $origin)) {
                        $surface[] = $polygon;
                    } else {
                        $rest[] = $polygon;
                    }
                }
                $surfaces[] = $surface;
                $bucket = $rest;
            }
        }

        return $surfaces;
    }

    /**
     * @param non-empty-list<int> $surface
     */
    private function planarOverlaps(array $surface): PlanarOverlaps
    {
        [$normal, $origin] = $this->plane($surface[0]);
        [$u, $w] = $this->basis($normal);
        $points = [];
        $polygons = [];
        foreach ($surface as $polygon) {
            $polygons[$polygon] = $this->polygonVertices[$polygon];
            foreach ($polygons[$polygon] as $vertex) {
                $points[$vertex] ??= $this->project($vertex, $origin, $u, $w);
            }
        }

        return new PlanarOverlaps($points, $polygons, $this->planeDistance);
    }

    /**
     * @param array{float, float, float} $origin
     * @param array{float, float, float} $u
     * @param array{float, float, float} $w
     * @return array{float, float}
     */
    private function project(int $vertex, array $origin, array $u, array $w): array
    {
        $point = $this->point($vertex);
        $offset = [$point[0] - $origin[0], $point[1] - $origin[1], $point[2] - $origin[2]];

        return [$this->dot($offset, $u), $this->dot($offset, $w)];
    }

    /**
     * Groups the polygons into areas, pinning the vertices areas share.
     *
     * @return list<list<int>>
     */
    private function areas(): array
    {
        $edgePolygons = [];
        foreach (array_keys($this->polygonVertices) as $polygon) {
            foreach ($this->directedEdges($polygon) as [$a, $b]) {
                $edgePolygons[$this->edgeKey($a, $b)][] = $polygon;
            }
        }

        $areaOf = [];
        $areas = [];
        foreach (array_keys($this->polygonVertices) as $seed) {
            if (isset($areaOf[$seed])) {
                continue;
            }

            $areaOf[$seed] = count($areas);
            $area = [$seed];
            [$normal, $origin] = $this->plane($seed);

            if ($this->fitsPlane($seed, $normal, $origin)) {
                for ($i = 0; $i < count($area); $i++) {
                    foreach ($this->directedEdges($area[$i]) as [$a, $b]) {
                        $key = $this->edgeKey($a, $b);
                        $sharing = $edgePolygons[$key];
                        if (count($sharing) !== 2 || isset($this->lockedEdges[$key])) {
                            continue;
                        }

                        $neighbour = $sharing[0] === $area[$i] ? $sharing[1] : $sharing[0];
                        if (! isset($areaOf[$neighbour])
                            && $this->polygonColour[$neighbour] === $this->polygonColour[$seed]
                            && $this->polygonContext[$neighbour] === $this->polygonContext[$seed]
                            && in_array([$b, $a], $this->directedEdges($neighbour), true)
                            && $this->fitsPlane($neighbour, $normal, $origin)
                        ) {
                            $areaOf[$neighbour] = $areaOf[$seed];
                            $area[] = $neighbour;
                        }
                    }
                }
            }

            $areas[] = $area;
        }

        unset($edgePolygons);

        $vertexArea = [];
        foreach ($areas as $index => $area) {
            foreach ($area as $polygon) {
                foreach ($this->polygonVertices[$polygon] as $vertex) {
                    if (($vertexArea[$vertex] ?? $index) !== $index) {
                        $this->pinned[$vertex] = true;
                    }
                    $vertexArea[$vertex] = $index;
                }
            }
        }

        return array_values(array_filter($areas, fn (array $area): bool => count($area) > 1));
    }

    /**
     * The area's optimised polygons as LDraw lines, or null to keep its original lines.
     *
     * @param list<int> $area
     * @return list<string>|null
     */
    private function optimizeArea(array $area): ?array
    {
        [$normal, $origin] = $this->plane($area[0]);
        [$u, $w] = $this->basis($normal);

        $local = [];
        $globals = [];
        $points = [];
        $points3d = [];
        $polygons = [];
        foreach ($area as $polygon) {
            $polygons[] = array_map(function (int $vertex) use (&$local, &$globals, &$points, &$points3d, $u, $w, $origin): int {
                if (! isset($local[$vertex])) {
                    $local[$vertex] = count($globals);
                    $globals[] = $vertex;
                    $points[] = $this->project($vertex, $origin, $u, $w);
                    $points3d[] = $this->point($vertex);
                }

                return $local[$vertex];
            }, $this->polygonVertices[$polygon]);
        }

        $pinned = [];
        foreach ($globals as $localId => $vertex) {
            if (isset($this->pinned[$vertex])) {
                $pinned[$localId] = true;
            }
        }

        $result = (new PlanarMesh($points, $points3d, $polygons, $pinned, $this->hasSubfiles, $this->planeDistance, $this->coplanarAngle, $this->vector))
            ->optimized();

        if (is_null($result)) {
            return null;
        }

        $colour = $this->polygonColour[$area[0]];

        return array_map(
            fn (array $polygon): string => $this->polygonText(
                $colour,
                array_map(fn (int $localId): int => $globals[$localId], $polygon),
            ),
            $result,
        );
    }

    /**
     * @param list<int> $vertices
     */
    private function polygonText(string $colour, array $vertices): string
    {
        return implode(' ', [
            count($vertices) === 3 ? '3' : '4',
            $colour,
            ...array_map(fn (int $vertex): string => $this->vertexText[$vertex], $vertices),
        ]);
    }

    /**
     * Whether the checker would accept the polygon: distinct, not colinear, and a quad convex and coplanar.
     *
     * @param list<int> $vertices
     */
    private function isValidPolygon(array $vertices): bool
    {
        if (count(array_unique($vertices)) !== count($vertices)) {
            return false;
        }

        $points = array_map(fn (int $vertex): array => $this->point($vertex), $vertices);

        if ($this->vector->hasColinearPoints($points) !== false) {
            return false;
        }

        return count($points) === 3
            || ($this->vector->quadShape($points) === QuadShape::Convex
                && $this->vector->getMaxCoplanarAngle($points) < $this->coplanarAngle);
    }

    /**
     * Whether every vertex is within the plane distance and the polygon faces within the coplanar angle.
     *
     * @param array{float, float, float} $normal
     * @param array{float, float, float} $origin
     */
    private function fitsPlane(int $polygon, array $normal, array $origin): bool
    {
        foreach ($this->polygonVertices[$polygon] as $vertex) {
            $point = $this->point($vertex);
            $offset = [$point[0] - $origin[0], $point[1] - $origin[1], $point[2] - $origin[2]];
            if (abs($this->dot($offset, $normal)) > $this->planeDistance) {
                return false;
            }
        }

        $cosine = max(-1.0, min(1.0, $this->dot($this->plane($polygon)[0], $normal)));

        return rad2deg(acos($cosine)) <= $this->coplanarAngle;
    }

    /**
     * The polygon's unit Newell normal, pointing the way its winding faces, and its centroid.
     *
     * @return array{array{float, float, float}, array{float, float, float}}
     */
    private function plane(int $polygon): array
    {
        $points = array_map(fn (int $vertex): array => $this->point($vertex), $this->polygonVertices[$polygon]);
        $count = count($points);
        $normal = [0.0, 0.0, 0.0];
        $centroid = [0.0, 0.0, 0.0];

        foreach ($points as $i => [$x, $y, $z]) {
            [$nx, $ny, $nz] = $points[($i + 1) % $count];
            $normal[0] += ($y - $ny) * ($z + $nz);
            $normal[1] += ($z - $nz) * ($x + $nx);
            $normal[2] += ($x - $nx) * ($y + $ny);
            $centroid = [$centroid[0] + $x / $count, $centroid[1] + $y / $count, $centroid[2] + $z / $count];
        }

        $length = sqrt($this->dot($normal, $normal));

        return [[$normal[0] / $length, $normal[1] / $length, $normal[2] / $length], $centroid];
    }

    /**
     * Two unit axes in the plane with u × w = normal, so polygons facing the normal run counter-clockwise.
     *
     * @param array{float, float, float} $normal
     * @return array{array{float, float, float}, array{float, float, float}}
     */
    private function basis(array $normal): array
    {
        $axis = abs($normal[0]) < 0.9 ? [1.0, 0.0, 0.0] : [0.0, 1.0, 0.0];
        $u = $this->cross($axis, $normal);
        $length = sqrt($this->dot($u, $u));
        $u = [$u[0] / $length, $u[1] / $length, $u[2] / $length];

        return [$u, $this->cross($normal, $u)];
    }

    /**
     * @return list<array{int, int}>
     */
    private function directedEdges(int $polygon): array
    {
        $vertices = $this->polygonVertices[$polygon];
        $count = count($vertices);

        return array_map(fn (int $i): array => [$vertices[$i], $vertices[($i + 1) % $count]], range(0, $count - 1));
    }

    /**
     * The vertex for the coordinates by value, so "1", "1.0" and "-0" match "1" and "0" but nothing is
     * rounded: merging nearly-equal vertices would write one line's text into another's polygons.
     *
     * @param list<string> $coordinates
     */
    private function vertexId(array $coordinates): int
    {
        [$x, $y, $z] = array_map(fn (string $coordinate): float => $this->unsignedZero((float) $coordinate), $coordinates);
        $key = "{$x} {$y} {$z}";

        if (! isset($this->vertexIds[$key])) {
            $this->vertexIds[$key] = count($this->xs);
            $this->xs[] = $x;
            $this->ys[] = $y;
            $this->zs[] = $z;
            $this->vertexText[] = implode(' ', $coordinates);
        }

        return $this->vertexIds[$key];
    }

    /**
     * @return array{float, float, float}
     */
    private function point(int $vertex): array
    {
        return [$this->xs[$vertex], $this->ys[$vertex], $this->zs[$vertex]];
    }

    /**
     * The value with -0 as 0, so they make the same key. Adding 0.0 doesn't do this: opcache optimizes it away.
     */
    private function unsignedZero(float $value): float
    {
        return $value == 0 ? 0.0 : $value;
    }

    private function edgeKey(int $a, int $b): int
    {
        return $a < $b ? ($a << 32) | $b : ($b << 32) | $a;
    }

    private function dot(array $a, array $b): float
    {
        return $a[0] * $b[0] + $a[1] * $b[1] + $a[2] * $b[2];
    }

    /**
     * @return array{float, float, float}
     */
    private function cross(array $a, array $b): array
    {
        return [
            $a[1] * $b[2] - $a[2] * $b[1],
            $a[2] * $b[0] - $a[0] * $b[2],
            $a[0] * $b[1] - $a[1] * $b[0],
        ];
    }

    private function reset(): void
    {
        $this->vertexIds = [];
        $this->xs = [];
        $this->ys = [];
        $this->zs = [];
        $this->vertexText = [];
        $this->pinned = [];
        $this->lockedEdges = [];
        $this->polygonLine = [];
        $this->polygonColour = [];
        $this->polygonContext = [];
        $this->polygonVertices = [];
        $this->nextPolygon = 0;
        $this->hasSubfiles = false;
        $this->united = [];
    }
}
