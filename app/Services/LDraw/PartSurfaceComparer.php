<?php

namespace App\Services\LDraw;

use App\Enums\PartType;
use App\Models\Part\Part;

/**
 * Compares the surfaces of two parts, with their subfiles resolved, whatever the colours and however the
 * surfaces are divided into polygons.
 *
 * Edge and conditional lines, the way polygons face, and texmap geometry with a fallback are not compared.
 *
 * @phpstan-type Point array{float, float, float}
 * @phpstan-type Matrix list<float> x, y, z, a to i as in a type 1 line
 * @phpstan-type Reference array{name: string, matrix: Matrix}
 * @phpstan-type Contents array{references: list<Reference>, polygons: array<int, string>} polygons are packed, by line number in the body
 */
class PartSurfaceComparer
{
    /** Subfile levels followed before the references are taken to be cyclic */
    private const MAX_DEPTH = 20;

    /** Polygons in one part, and those of them not shared with the other, above which comparing would take too much memory */
    private const MAX_POLYGONS = 200_000;
    private const MAX_UNSHARED_POLYGONS = 20_000;

    /** Comparisons between polygons, for each distance, above which comparing would take too long */
    private const MAX_STEPS = 20_000_000;

    /** Furthest, in LDU, a piece may be from the polygon it was cut from, which may be slightly bent */
    private const SOURCE_DISTANCE = 0.003;

    private float $matchDistance;
    private float $minorDistance;

    /** @var array<string, string> name as referenced => body */
    private array $bodies = [];

    /** @var array<string, int> name as referenced => lines before the body */
    private array $headerLines = [];

    /** @var array<string, Contents|null> */
    private array $contents = [];

    /** @var array<string, int|null> */
    private array $heights = [];

    public function __construct()
    {
        $this->matchDistance = (float) config('ldraw.check.surface_match_distance');
        $this->minorDistance = (float) config('ldraw.check.surface_minor_distance');
    }

    /**
     * An official part is compared using official files only, an unofficial one using the unofficial version
     * of each file that has one.
     *
     * @return SurfaceDifference|null null when a subfile is missing or the parts are too large to compare
     */
    public function compare(Part $part, Part $base): ?SurfaceDifference
    {
        $this->loadSubfiles($part, $base);

        $partContents = $this->parse($part->body->body);
        $baseContents = $this->parse($base->body->body);
        $remaining = $this->cancelIdentical($partContents, $baseContents);
        if ($remaining === null) {
            return null;
        }
        [$partOnly, $baseOnly] = $remaining;
        if ($partOnly === [] && $baseOnly === []) {
            return new SurfaceDifference();
        }

        $difference = null;
        foreach ([$this->matchDistance, $this->minorDistance] as $distance) {
            $steps = self::MAX_STEPS;
            $extra = $this->unmatched($partOnly, $baseOnly, $baseContents, $distance, $steps);
            $missing = $extra === null ? null : $this->unmatched($baseOnly, $partOnly, $partContents, $distance, $steps);
            if ($missing === null) {
                return null;
            }

            if ($extra['largest'] === null && $missing['largest'] === null) {
                return $difference === null
                    ? new SurfaceDifference()
                    : new SurfaceDifference(
                        $difference->missingArea,
                        $difference->extraArea,
                        $difference->missingFace,
                        $difference->extraFace,
                        true
                    );
            }

            $difference = new SurfaceDifference(
                $missing['area'],
                $extra['area'],
                $this->faceOf($missing['largest'], $base, $baseContents),
                $this->faceOf($extra['largest'], $part, $partContents),
            );
        }

        return $difference;
    }

    /**
     * What the other part's surface does not have of the polygons.
     *
     * @param list<string> $polygons
     * @param list<string> $otherPolygons the other part's polygons after dropping shared ones
     * @param Contents $otherContents
     * @return array{area: float, largestArea: float, largest: list<Point>|null}|null null when it would take too much
     */
    private function unmatched(array $polygons, array $otherPolygons, array $otherContents, float $distance, int &$steps): ?array
    {
        if (count($polygons) > self::MAX_UNSHARED_POLYGONS) {
            return null;
        }

        $pieces = (new Surface($this->unpackAll($polygons)))->outside($this->unpackAll($otherPolygons), $distance, $steps);
        if ($pieces === null || count($pieces) > self::MAX_UNSHARED_POLYGONS) {
            return null;
        }

        // Shared polygons can still cover the rest, where polygons overlap
        $surface = $this->surfaceOf($pieces);
        unset($pieces);
        $pieces = $surface->outside($this->allPolygons($otherContents, ''), $distance, $steps);
        if ($pieces === null) {
            return null;
        }

        $unmatched = ['area' => 0.0, 'largestArea' => 0.0, 'largest' => null];
        foreach ($pieces as ['points' => $points, 'area' => $area]) {
            $unmatched['area'] += $area;
            if ($area > $unmatched['largestArea']) {
                $unmatched['largestArea'] = $area;
                $unmatched['largest'] = $points;
            }
        }

        return $unmatched;
    }

    /**
     * The line of the part or its subfiles that the piece of its surface was cut from.
     *
     * @param list<Point>|null $piece
     * @param Contents $contents
     */
    private function faceOf(?array $piece, Part $part, array $contents): ?SurfaceFace
    {
        if ($piece === null) {
            return null;
        }

        $surface = $this->surfaceOf([['points' => $piece]]);
        $name = Part::missingName($part->filename);
        $steps = self::MAX_STEPS;
        foreach ($this->allPolygons($contents, $name) as $source => $polygon) {
            if ($surface->outside([$polygon], self::SOURCE_DISTANCE, $steps) === []) {
                [$file, $line] = $source;
                $headerLines = $file === $name ? $this->countHeaderLines($part) : $this->headerLines[$file];

                return new SurfaceFace(str_replace('/', '\\', $file), $headerLines + $line, $polygon);
            }
        }

        return null;
    }

    /**
     * The lines Part::get() puts before the body.
     */
    private function countHeaderLines(Part $part): int
    {
        return substr_count(rtrim($part->header), "\n") + 2;
    }

    /**
     * @param list<array{points: list<Point>}> $pieces
     */
    private function surfaceOf(array $pieces): Surface
    {
        $polygons = [];
        foreach ($pieces as ['points' => $points]) {
            for ($i = 2; $i < count($points); $i++) {
                $polygons[] = [$points[0], $points[$i - 1], $points[$i]];
            }
        }

        return new Surface($polygons);
    }

    /**
     * Every polygon of the file and its subfiles, one at a time as a large part has more than fit in memory.
     * The subfiles must have been checked with subfileHeight().
     *
     * @param Contents $contents
     * @param Matrix|null $matrix
     * @return iterable<array{string, int}, list<Point>> by file name and line number in the body
     */
    private function allPolygons(array $contents, string $name, ?array $matrix = null): iterable
    {
        foreach ($contents['polygons'] as $line => $polygon) {
            yield [$name, $line] => $matrix === null ? $this->unpack($polygon) : $this->transformPolygon($matrix, $this->unpack($polygon));
        }
        foreach ($contents['references'] as $reference) {
            yield from $this->allPolygons(
                $this->subfile($reference['name']),
                $reference['name'],
                $matrix === null ? $reference['matrix'] : $this->multiply($matrix, $reference['matrix'])
            );
        }
    }

    /**
     * The polygons only one of the files has, after dropping the references and polygons they share. A pattern
     * usually shares most of its subfiles with its base, so few need expanding.
     *
     * The references with the most levels below them are expanded first. The files then have every reference to a
     * subfile at the same time, however deep each nests it, so shared ones are dropped without being expanded.
     *
     * @param Contents $first
     * @param Contents $second
     * @return array{list<string>, list<string>}|null null when a subfile is missing or there are too many
     */
    private function cancelIdentical(array $first, array $second): ?array
    {
        $height = 0;
        foreach ([...$first['references'], ...$second['references']] as $reference) {
            $referenceHeight = $this->subfileHeight($reference['name']);
            if ($referenceHeight === null) {
                return null;
            }
            $height = max($height, $referenceHeight);
        }

        for (; $height > 0; $height--) {
            [$first['references'], $second['references']] = $this->withoutShared(
                $first['references'],
                $second['references'],
                fn (array $reference): string => $reference['name'] . ' ' . $this->pointKey($reference['matrix'])
            );
            $first = $this->expand($first, $height);
            $second = $this->expand($second, $height);
            if ($first === null || $second === null) {
                return null;
            }
        }

        return $this->withoutShared($first['polygons'], $second['polygons'], $this->polygonKey(...));
    }

    /**
     * The levels of files from the subfile down, 1 when it references none.
     *
     * @return int|null null when a file is missing or the references are cyclic
     */
    private function subfileHeight(string $name, int $depth = 1): ?int
    {
        if (array_key_exists($name, $this->heights)) {
            return $this->heights[$name];
        }

        $file = $this->subfile($name);
        if ($file === null || $depth > self::MAX_DEPTH) {
            return $this->heights[$name] = null;
        }

        $height = 1;
        foreach ($file['references'] as $reference) {
            $below = $this->subfileHeight($reference['name'], $depth + 1);
            if ($below === null) {
                return $this->heights[$name] = null;
            }
            $height = max($height, $below + 1);
        }

        return $this->heights[$name] = $height;
    }

    /**
     * @template T
     * @param list<T> $first
     * @param list<T> $second
     * @param callable(T): string $key
     * @return array{list<T>, list<T>}
     */
    private function withoutShared(array $first, array $second, callable $key): array
    {
        if ($first === [] || $second === []) {
            return [$first, $second];
        }

        // Counts by the hash of the key take a fraction of the memory the keys would
        $hash = fn (mixed $item): int => unpack('q', hash('xxh3', $key($item), true))[1];
        $unmatched = [];
        foreach ($second as $item) {
            $itemHash = $hash($item);
            $unmatched[$itemHash] = ($unmatched[$itemHash] ?? 0) + 1;
        }
        $firstOnly = [];
        $shared = [];
        foreach ($first as $item) {
            $itemHash = $hash($item);
            if (($unmatched[$itemHash] ?? 0) > 0) {
                $unmatched[$itemHash]--;
                $shared[$itemHash] = ($shared[$itemHash] ?? 0) + 1;
            } else {
                $firstOnly[] = $item;
            }
        }
        $secondOnly = [];
        foreach ($second as $item) {
            $itemHash = $hash($item);
            if (($shared[$itemHash] ?? 0) > 0) {
                $shared[$itemHash]--;
            } else {
                $secondOnly[] = $item;
            }
        }

        return [$firstOnly, $secondOnly];
    }

    /**
     * Replaces each reference to a subfile of the height by the contents of the subfile.
     *
     * @param Contents $contents
     * @return Contents|null null when there are too many polygons
     */
    private function expand(array $contents, int $height): ?array
    {
        $references = [];
        $polygons = $contents['polygons'];
        foreach ($contents['references'] as $reference) {
            ['name' => $name, 'matrix' => $matrix] = $reference;
            if ($this->subfileHeight($name) !== $height) {
                $references[] = $reference;
                continue;
            }

            $file = $this->subfile($name);
            if (count($polygons) + count($file['polygons']) + count($references) + count($file['references']) > self::MAX_POLYGONS) {
                return null;
            }
            foreach ($file['references'] as $nested) {
                $references[] = ['name' => $nested['name'], 'matrix' => $this->multiply($matrix, $nested['matrix'])];
            }
            foreach ($file['polygons'] as $polygon) {
                $polygons[] = $this->pack($this->transformPolygon($matrix, $this->unpack($polygon)));
            }
        }

        return ['references' => $references, 'polygons' => $polygons];
    }

    private function loadSubfiles(Part $part, Part $base): void
    {
        $this->contents = [];
        $this->heights = [];
        $this->bodies = [];
        $this->headerLines = [];
        Part::query()
            ->select(['id', 'filename', 'header'])
            ->with('body')
            ->whereIn('id', Part::idsUsedBy(Part::whereKey([$part->id, $base->id])))
            ->whereIn('type', PartType::datFormat())
            ->when(
                $part->isUnofficial(),
                fn ($query) => $query->doesntHave('unofficial_part'),
                fn ($query) => $query->official()
            )
            ->get()
            ->each(function (Part $subfile): void {
                $name = Part::missingName($subfile->filename);
                $this->bodies[$name] = $subfile->body->body;
                $this->headerLines[$name] = $this->countHeaderLines($subfile);
            });
    }

    /**
     * @return Contents|null
     */
    private function subfile(string $name): ?array
    {
        if (! array_key_exists($name, $this->contents)) {
            $this->contents[$name] = isset($this->bodies[$name]) ? $this->parse($this->bodies[$name]) : null;
        }

        return $this->contents[$name];
    }

    /**
     * Reads only the lines needed: a full parse of each subfile would take longer than the comparison.
     *
     * @return Contents
     */
    private function parse(string $body): array
    {
        $references = [];
        $polygons = [];
        foreach (explode("\n", $body) as $index => $line) {
            $line = trim($line);
            $type = $line[0] ?? '';
            if ($type !== '1' && $type !== '3' && $type !== '4') {
                continue;
            }

            $values = preg_split('/\s+/', $line, $type === '1' ? 15 : -1);
            if ($type === '1') {
                if (count($values) === 15) {
                    $references[] = [
                        'name' => str_replace('\\', '/', strtolower($values[14])),
                        'matrix' => array_map(floatval(...), array_slice($values, 2, 12)),
                    ];
                }
            } elseif (count($values) >= 2 + 3 * (int) $type) {
                $polygons[$index + 1] = pack('d*', ...array_map(floatval(...), array_slice($values, 2, 3 * (int) $type)));
            }
        }

        return ['references' => $references, 'polygons' => $polygons];
    }

    /**
     * The polygon as a string, which takes about a seventh of the memory.
     *
     * @param list<Point> $points
     */
    private function pack(array $points): string
    {
        return pack('d*', ...array_merge(...$points));
    }

    /**
     * @return list<Point>
     */
    private function unpack(string $polygon): array
    {
        return array_chunk(unpack('d*', $polygon), 3);
    }

    /**
     * @param list<string> $polygons
     * @return iterable<list<Point>>
     */
    private function unpackAll(array $polygons): iterable
    {
        foreach ($polygons as $polygon) {
            yield $this->unpack($polygon);
        }
    }

    /**
     * @param list<float> $values
     */
    private function pointKey(array $values): string
    {
        $key = '';
        foreach ($values as $value) {
            $key .= (int) round($value * 1000) . ' ';
        }

        return $key;
    }

    /**
     * The same for polygons with the same corners, whichever comes first and whichever way they face.
     */
    private function polygonKey(string $polygon): string
    {
        $keys = array_map($this->pointKey(...), $this->unpack($polygon));
        sort($keys);

        return implode('/', $keys);
    }

    /**
     * @param Matrix $matrix
     * @param list<Point> $polygon
     * @return list<Point>
     */
    private function transformPolygon(array $matrix, array $polygon): array
    {
        $transformed = [];
        foreach ($polygon as $point) {
            $transformed[] = $this->transform($matrix, $point);
        }

        return $transformed;
    }

    /**
     * @param Matrix $m
     * @param Point $p
     * @return Point
     */
    private function transform(array $m, array $p): array
    {
        return [
            $m[3] * $p[0] + $m[4] * $p[1] + $m[5] * $p[2] + $m[0],
            $m[6] * $p[0] + $m[7] * $p[1] + $m[8] * $p[2] + $m[1],
            $m[9] * $p[0] + $m[10] * $p[1] + $m[11] * $p[2] + $m[2],
        ];
    }

    /**
     * @param Matrix $outer
     * @param Matrix $inner
     * @return Matrix
     */
    private function multiply(array $outer, array $inner): array
    {
        $product = $this->transform($outer, [$inner[0], $inner[1], $inner[2]]);
        foreach ([3, 6, 9] as $row) {
            foreach ([3, 4, 5] as $column) {
                $product[] = $outer[$row] * $inner[$column]
                    + $outer[$row + 1] * $inner[$column + 3]
                    + $outer[$row + 2] * $inner[$column + 6];
            }
        }

        return $product;
    }
}
