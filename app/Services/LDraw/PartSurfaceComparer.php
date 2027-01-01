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
 * @phpstan-type Reference array{name: string, matrix: Matrix, source: string}
 * @phpstan-type Contents array{references: list<Reference>, polygons: list<string>} polygons are packed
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

    /** Bytes at the end of a packed polygon that give the line it is from */
    private const SOURCE_BYTES = 8;

    private float $matchDistance;
    private float $minorDistance;

    /** @var array<string, string> name as referenced => body */
    private array $bodies = [];

    /** @var array<string, int> name as referenced => lines before the body */
    private array $headerLines = [];

    /** @var array<string, true> names as referenced */
    private array $primitives = [];

    /** @var list<string> the files polygons are from */
    private array $sourceFiles = [];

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

        $partContents = $this->parse($part->body->body, basename($part->filename), $this->countHeaderLines($part));
        $baseContents = $this->parse($base->body->body, basename($base->filename), $this->countHeaderLines($base));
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

            if ($extra === [] && $missing === []) {
                return $difference === null
                    ? new SurfaceDifference()
                    : new SurfaceDifference($difference->missing, $difference->extra, true);
            }

            $difference = new SurfaceDifference($missing, $extra);
        }

        return $difference;
    }

    /**
     * What the other part's surface does not have of the polygons, by the file they are from.
     *
     * @param list<string> $polygons
     * @param list<string> $otherPolygons the other part's polygons after dropping shared ones
     * @param Contents $otherContents
     * @return list<SurfaceFileDifference>|null largest area first, null when it would take too much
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
        $pieces = $surface->outside($this->allPolygons($otherContents), $distance, $steps);
        if ($pieces === null) {
            return null;
        }

        $files = [];
        foreach ($pieces as ['polygon' => $id, 'area' => $area]) {
            ['file' => $file, 'line' => $line] = unpack('Vfile/Vline', $this->sourceOf($polygons[$id]));
            $files[$file] ??= ['area' => 0.0, 'largestArea' => 0.0, 'line' => 0, 'polygon' => 0];
            $files[$file]['area'] += $area;
            if ($area > $files[$file]['largestArea']) {
                $files[$file] = [...$files[$file], 'largestArea' => $area, 'line' => $line, 'polygon' => $id];
            }
        }
        uasort($files, fn (array $a, array $b): int => $b['area'] <=> $a['area']);

        return array_map(
            fn (int $file, array $found): SurfaceFileDifference => new SurfaceFileDifference(
                str_replace('/', '\\', $this->sourceFiles[$file]),
                $found['area'],
                $found['line'],
                $this->unpack($polygons[$found['polygon']]),
            ),
            array_keys($files),
            $files
        );
    }

    /**
     * The lines Part::get() puts before the body.
     */
    private function countHeaderLines(Part $part): int
    {
        return substr_count(rtrim($part->header), "\n") + 2;
    }

    /**
     * @param list<array{polygon: int, points: list<Point>, area: float}> $pieces
     */
    private function surfaceOf(array $pieces): Surface
    {
        return new Surface((function () use ($pieces): iterable {
            foreach ($pieces as ['polygon' => $id, 'points' => $points]) {
                for ($i = 2; $i < count($points); $i++) {
                    yield $id => [$points[0], $points[$i - 1], $points[$i]];
                }
            }
        })());
    }

    /**
     * Every polygon of the file and its subfiles, one at a time as a large part has more than fit in memory.
     * The subfiles must have been checked with subfileHeight().
     *
     * @param Contents $contents
     * @param Matrix|null $matrix
     * @return iterable<list<Point>>
     */
    private function allPolygons(array $contents, ?array $matrix = null): iterable
    {
        foreach ($contents['polygons'] as $polygon) {
            yield $matrix === null ? $this->unpack($polygon) : $this->transformPolygon($matrix, $this->unpack($polygon));
        }
        foreach ($contents['references'] as $reference) {
            yield from $this->allPolygons(
                $this->subfile($reference['name']),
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
     * Replaces each reference to a subfile of the height by the contents of the subfile. Those of a primitive
     * count as from the line that uses it, as that is the one to look at.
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
            $source = isset($this->primitives[$name]) ? $reference['source'] : null;
            foreach ($file['references'] as $nested) {
                $references[] = [
                    'name' => $nested['name'],
                    'matrix' => $this->multiply($matrix, $nested['matrix']),
                    'source' => $source ?? $nested['source'],
                ];
            }
            foreach ($file['polygons'] as $polygon) {
                $polygons[] = $this->pack($this->transformPolygon($matrix, $this->unpack($polygon)), $source ?? $this->sourceOf($polygon));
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
        $this->primitives = [];
        $this->sourceFiles = [];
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
                if (str_starts_with($subfile->filename, 'p/')) {
                    $this->primitives[$name] = true;
                }
            });
    }

    /**
     * @return Contents|null
     */
    private function subfile(string $name): ?array
    {
        if (! array_key_exists($name, $this->contents)) {
            $this->contents[$name] = isset($this->bodies[$name])
                ? $this->parse($this->bodies[$name], $name, $this->headerLines[$name])
                : null;
        }

        return $this->contents[$name];
    }

    /**
     * Reads only the lines needed: a full parse of each subfile would take longer than the comparison.
     *
     * @return Contents
     */
    private function parse(string $body, string $name, int $headerLines): array
    {
        $file = count($this->sourceFiles);
        $this->sourceFiles[] = $name;
        $references = [];
        $polygons = [];
        foreach (explode("\n", $body) as $index => $line) {
            $line = trim($line);
            $type = $line[0] ?? '';
            if ($type !== '1' && $type !== '3' && $type !== '4') {
                continue;
            }

            $source = pack('VV', $file, $headerLines + $index + 1);
            $values = preg_split('/\s+/', $line, $type === '1' ? 15 : -1);
            if ($type === '1') {
                if (count($values) === 15) {
                    $references[] = [
                        'name' => str_replace('\\', '/', strtolower($values[14])),
                        'matrix' => array_map(floatval(...), array_slice($values, 2, 12)),
                        'source' => $source,
                    ];
                }
            } elseif (count($values) >= 2 + 3 * (int) $type) {
                $polygons[] = pack('d*', ...array_map(floatval(...), array_slice($values, 2, 3 * (int) $type))) . $source;
            }
        }

        return ['references' => $references, 'polygons' => $polygons];
    }

    /**
     * The polygon and the line it is from as a string, which takes about a seventh of the memory.
     *
     * @param list<Point> $points
     */
    private function pack(array $points, string $source): string
    {
        return pack('d*', ...array_merge(...$points)) . $source;
    }

    private function sourceOf(string $polygon): string
    {
        return substr($polygon, -self::SOURCE_BYTES);
    }

    /**
     * @return list<Point>
     */
    private function unpack(string $polygon): array
    {
        return array_chunk(unpack('d*', substr($polygon, 0, -self::SOURCE_BYTES)), 3);
    }

    /**
     * @param list<string> $polygons
     * @return iterable<int, list<Point>>
     */
    private function unpackAll(array $polygons): iterable
    {
        foreach ($polygons as $id => $polygon) {
            yield $id => $this->unpack($polygon);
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
