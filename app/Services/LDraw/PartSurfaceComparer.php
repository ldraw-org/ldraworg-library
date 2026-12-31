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
 * @phpstan-type Contents array{references: list<Reference>, polygons: list<list<Point>>}
 */
class PartSurfaceComparer
{
    /** Subfile levels followed before the references are taken to be cyclic */
    private const MAX_DEPTH = 20;

    /** Polygons in one part, and comparisons between them, above which comparing would take too long */
    private const MAX_POLYGONS = 200_000;
    private const MAX_STEPS = 20_000_000;

    private float $matchDistance;
    private float $minorDistance;

    /** @var array<string, string> name as referenced => body */
    private array $bodies = [];

    /** @var array<string, Contents|null> */
    private array $contents = [];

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

        $steps = self::MAX_STEPS;
        $full = null;
        $difference = null;
        foreach ([$this->matchDistance, $this->minorDistance] as $distance) {
            $partSurface = new Surface($partOnly);
            $baseSurface = new Surface($baseOnly);
            $extra = $partSurface->outside($baseSurface, $distance, $steps);
            $missing = $baseSurface->outside($partSurface, $distance, $steps);
            if ($extra === null || $missing === null) {
                return null;
            }

            if ($extra !== [] || $missing !== []) {
                // What was cancelled can still cover the rest, where polygons overlap
                $full ??= $this->fullSurfaces($partContents, $baseContents);
                if ($full === null) {
                    return null;
                }
                $extra = $this->surfaceOf($extra)->outside($full[1], $distance, $steps);
                $missing = $this->surfaceOf($missing)->outside($full[0], $distance, $steps);
                if ($extra === null || $missing === null) {
                    return null;
                }
            }

            if ($extra === [] && $missing === []) {
                return $difference === null
                    ? new SurfaceDifference()
                    : new SurfaceDifference($difference->missingArea, $difference->extraArea, $difference->location, true);
            }
            $difference = $this->difference($missing, $extra);
        }

        return $difference;
    }

    /**
     * @param list<array{points: list<Point>, area: float}> $missing
     * @param list<array{points: list<Point>, area: float}> $extra
     */
    private function difference(array $missing, array $extra): SurfaceDifference
    {
        $largest = null;
        foreach ([...$missing, ...$extra] as $piece) {
            if ($largest === null || $piece['area'] > $largest['area']) {
                $largest = $piece;
            }
        }
        $corners = count($largest['points']);

        return new SurfaceDifference(
            array_sum(array_column($missing, 'area')),
            array_sum(array_column($extra, 'area')),
            array_map(fn (int $axis): float => array_sum(array_column($largest['points'], $axis)) / $corners, [0, 1, 2]),
        );
    }

    /**
     * @param list<array{points: list<Point>, area: float}> $pieces
     */
    private function surfaceOf(array $pieces): Surface
    {
        $triangles = [];
        foreach ($pieces as ['points' => $points]) {
            for ($i = 2; $i < count($points); $i++) {
                $triangles[] = [$points[0], $points[$i - 1], $points[$i]];
            }
        }

        return new Surface($triangles);
    }

    /**
     * @param Contents $partContents
     * @param Contents $baseContents
     * @return array{Surface, Surface}|null
     */
    private function fullSurfaces(array $partContents, array $baseContents): ?array
    {
        // Nothing cancels against an empty file, so these are all of each part's polygons
        $empty = ['references' => [], 'polygons' => []];
        $part = $this->cancelIdentical($partContents, $empty);
        $base = $this->cancelIdentical($baseContents, $empty);

        return $part === null || $base === null ? null : [new Surface($part[0]), new Surface($base[0])];
    }

    /**
     * The polygons only one of the files has, after dropping the references and polygons they share at each
     * subfile level. A pattern usually shares most of its subfiles with its base, so few need expanding.
     *
     * @param Contents $first
     * @param Contents $second
     * @return array{list<list<Point>>, list<list<Point>>}|null null when a subfile is missing or there are too many
     */
    private function cancelIdentical(array $first, array $second): ?array
    {
        for ($depth = 0; $depth < self::MAX_DEPTH; $depth++) {
            [$first['references'], $second['references']] = $this->withoutShared(
                $first['references'],
                $second['references'],
                fn (array $reference): string => $reference['name'] . ' ' . $this->pointKey($reference['matrix'])
            );

            if ($first['references'] === [] && $second['references'] === []) {
                return $this->withoutShared($first['polygons'], $second['polygons'], $this->polygonKey(...));
            }

            $first = $this->expand($first);
            $second = $this->expand($second);
            if ($first === null || $second === null) {
                return null;
            }
        }

        return null;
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

        $byKey = [];
        foreach ($second as $id => $item) {
            $byKey[$key($item)][] = $id;
        }
        $firstOnly = [];
        foreach ($first as $item) {
            $itemKey = $key($item);
            if (empty($byKey[$itemKey])) {
                $firstOnly[] = $item;
            } else {
                unset($second[array_pop($byKey[$itemKey])]);
            }
        }

        return [$firstOnly, array_values($second)];
    }

    /**
     * Replaces each reference by the contents of its file.
     *
     * @param Contents $contents
     * @return Contents|null
     */
    private function expand(array $contents): ?array
    {
        $references = [];
        $polygons = $contents['polygons'];
        foreach ($contents['references'] as ['name' => $name, 'matrix' => $matrix]) {
            $file = $this->subfile($name);
            if ($file === null || count($polygons) + count($references) > self::MAX_POLYGONS) {
                return null;
            }
            foreach ($file['references'] as $reference) {
                $references[] = ['name' => $reference['name'], 'matrix' => $this->multiply($matrix, $reference['matrix'])];
            }
            foreach ($file['polygons'] as $points) {
                $polygon = [];
                foreach ($points as $point) {
                    $polygon[] = $this->transform($matrix, $point);
                }
                $polygons[] = $polygon;
            }
        }

        return ['references' => $references, 'polygons' => $polygons];
    }

    private function loadSubfiles(Part $part, Part $base): void
    {
        $this->contents = [];
        $this->bodies = Part::query()
            ->select(['id', 'filename'])
            ->with('body')
            ->whereIn('id', Part::idsUsedBy(Part::whereKey([$part->id, $base->id])))
            ->whereIn('type', PartType::datFormat())
            ->when(
                $part->isUnofficial(),
                fn ($query) => $query->doesntHave('unofficial_part'),
                fn ($query) => $query->official()
            )
            ->get()
            ->mapWithKeys(fn (Part $subfile): array => [Part::missingName($subfile->filename) => $subfile->body->body])
            ->all();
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
        foreach (explode("\n", $body) as $line) {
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
                $polygons[] = array_chunk(array_map(floatval(...), array_slice($values, 2, 3 * (int) $type)), 3);
            }
        }

        return ['references' => $references, 'polygons' => $polygons];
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
     *
     * @param list<Point> $points
     */
    private function polygonKey(array $points): string
    {
        $keys = array_map($this->pointKey(...), $points);
        sort($keys);

        return implode('/', $keys);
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
