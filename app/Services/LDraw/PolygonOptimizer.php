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
 * lines are dropped. No vertex is added and every coordinate keeps its original text.
 *
 * Not optimised, and their vertices pinned: textured geometry (texmap START to FALLBACK or END, NEXT,
 * and "0 !:" lines), colour 24, and lines the checker would reject. Type 2 and 5 lines pin their
 * vertices, and an edge line on a shared edge splits the area there. Subfile geometry is not resolved.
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

    /** @var list<int> */
    private array $polygonLine = [];

    /** @var list<string> */
    private array $polygonColour = [];

    /** @var list<int> clip state and texmap fallback section: polygons only share an area within one */
    private array $polygonContext = [];

    /** @var list<list<int>> */
    private array $polygonVertices = [];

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

        $replacements = [];
        foreach ($this->areas() as $area) {
            $polygons = $this->optimizeArea($area);
            if (is_null($polygons)) {
                continue;
            }

            $lineNumbers = array_map(fn (int $polygon): int => $this->polygonLine[$polygon], $area);
            foreach ($lineNumbers as $lineNumber) {
                $replacements[$lineNumber] = [];
            }
            $replacements[min($lineNumbers)] = $polygons;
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
            $this->polygonLine[] = $lineNumber;
            $this->polygonColour[] = $tokens[1];
            $this->polygonContext[] = $context;
            $this->polygonVertices[] = $vertices;

            return;
        }

        foreach ($vertices as $vertex) {
            $this->pinned[$vertex] = true;
        }
    }

    /**
     * Groups the polygons into areas, pinning the vertices areas share.
     *
     * @return list<list<int>>
     */
    private function areas(): array
    {
        $polygonCount = count($this->polygonVertices);
        $edgePolygons = [];
        for ($polygon = 0; $polygon < $polygonCount; $polygon++) {
            foreach ($this->directedEdges($polygon) as [$a, $b]) {
                $edgePolygons[$this->edgeKey($a, $b)][] = $polygon;
            }
        }

        $areaOf = [];
        $areas = [];
        for ($seed = 0; $seed < $polygonCount; $seed++) {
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
                    $point = $this->point($vertex);
                    $offset = [$point[0] - $origin[0], $point[1] - $origin[1], $point[2] - $origin[2]];
                    $points[] = [$this->dot($offset, $u), $this->dot($offset, $w)];
                    $points3d[] = $point;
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

        $result = (new PlanarMesh($points, $points3d, $polygons, $pinned, $this->planeDistance, $this->coplanarAngle, $this->vector))
            ->optimized();

        if (is_null($result)) {
            return null;
        }

        $colour = $this->polygonColour[$area[0]];

        return array_map(
            fn (array $polygon): string => implode(' ', [
                count($polygon) === 3 ? '3' : '4',
                $colour,
                ...array_map(fn (int $localId): string => $this->vertexText[$globals[$localId]], $polygon),
            ]),
            $result,
        );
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
        [$x, $y, $z] = array_map(fn (string $coordinate): float => (float) $coordinate + 0.0, $coordinates);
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
    }
}
