<?php

use App\Models\LdrawColour;
use App\Services\LDraw\PolygonOptimizer;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

const OPTIMIZER_TEST_HEADER = "0 Test\n0 Name: 123.dat\n0 BFC CERTIFY CCW\n";

/**
 * @return list<string> the optimized body lines
 */
function optimizedBodyLines(string $body): array
{
    $optimized = app(PolygonOptimizer::class)->optimize(OPTIMIZER_TEST_HEADER . $body);

    return array_slice(explode("\r\n", rtrim($optimized, "\r\n")), 3);
}

/**
 * Polygons rotated to start at their smallest vertex, which keeps their winding, then sorted.
 *
 * @param list<string> $lines
 * @return list<string>
 */
function canonicalPolygons(array $lines): array
{
    $polygons = array_map(function (string $line): string {
        $tokens = explode(' ', $line);
        if (! in_array($tokens[0], ['3', '4'], true)) {
            return $line;
        }

        $vertices = array_map(fn (array $vertex): string => implode(' ', $vertex), array_chunk(array_slice($tokens, 2), 3));
        $start = array_search(min($vertices), $vertices, true);
        $rotated = [...array_slice($vertices, $start), ...array_slice($vertices, 0, $start)];

        return implode(' ', [$tokens[0], $tokens[1], ...$rotated]);
    }, $lines);
    sort($polygons);

    return $polygons;
}

beforeEach(function () {
    LdrawColour::factory()->create(['code' => '4']);
    LdrawColour::factory()->create(['code' => '16']);
    LdrawColour::factory()->create(['code' => '24']);
});

it('matches vertices written with -0 to those written with 0', function () {
    $body = "4 16 0 0 0 0 0 1 1 0 1 1 0 0\n4 16 1 0 -0 1 0 1 2 0 1 2 0 -0";

    expect(optimizedBodyLines($body))->toHaveCount(1);
});

it('removes a covered polygon whose plane offset rounds to -0', function () {
    $body = "4 16 0 0 0 4 0 0 4 4 0 0 4 0\n3 16 1 1 -0.0005 2 1 -0.0005 2 2 -0.0005";

    expect(optimizedBodyLines($body))->toHaveCount(1);
});

it('merges a grid of quads into one quad with the same winding', function (bool $reversed) {
    $quad = fn (string ...$vertices): string => '4 16 ' . implode(' ', $reversed ? array_reverse($vertices) : $vertices);
    $body = implode("\n", [
        $quad('0 0 0', '0 0 1', '1 0 1', '1 0 0'),
        $quad('1 0 0', '1 0 1', '2 0 1', '2 0 0'),
        $quad('0 0 1', '0 0 2', '1 0 2', '1 0 1'),
        $quad('1 0 1', '1 0 2', '2 0 2', '2 0 1'),
    ]);

    $lines = optimizedBodyLines($body);

    expect(canonicalPolygons($lines))->toBe(canonicalPolygons([$quad('0 0 0', '0 0 2', '2 0 2', '2 0 0')]))
        ->and(OPTIMIZER_TEST_HEADER . implode("\n", $lines))->toHaveCheckResult(true, 'ValidLines');
})->with(['counter-clockwise' => false, 'clockwise' => true]);

it('re-triangulates a fan to pair the best-shaped quad', function () {
    // A house: a 2x2 square with a roof point. Fanned from a corner, no pairing gives the square.
    $lines = optimizedBodyLines(implode("\n", [
        '3 16 0 0 0 2 0 0 2 2 0',
        '3 16 0 0 0 2 2 0 1 3 0',
        '3 16 0 0 0 1 3 0 0 2 0',
    ]));

    expect(canonicalPolygons($lines))->toBe(canonicalPolygons([
        '4 16 0 0 0 2 0 0 2 2 0 0 2 0',
        '3 16 2 2 0 1 3 0 0 2 0',
    ]));
});

it('keeps a vertex that another line uses', function () {
    $lines = optimizedBodyLines(implode("\n", [
        '4 16 0 0 0 1 0 0 1 1 0 0 1 0',
        '4 16 1 0 0 2 0 0 2 1 0 1 1 0',
        '4 16 0 1 0 1 1 0 1 2 0 0 2 0',
        '4 16 1 1 0 2 1 0 2 2 0 1 2 0',
        '5 24 1 0 0 1 0 -1 0 0 0 2 0 0',
    ]));

    $polygons = array_filter($lines, fn (string $line): bool => $line[0] === '4' || $line[0] === '3');
    $vertices = array_merge(...array_map(
        fn (string $line): array => array_map(fn (array $vertex): string => implode(' ', $vertex), array_chunk(array_slice(explode(' ', $line), 2), 3)),
        $polygons,
    ));

    expect($vertices)->toContain('1 0 0')->not->toContain('1 1 0', '0 1 0', '2 1 0', '1 2 0')
        ->and(OPTIMIZER_TEST_HEADER . implode("\n", $lines))->toHaveCheckResult(true, 'ValidLines');
});

it('puts an area at its first line and keeps the other lines in place', function () {
    $lines = optimizedBodyLines(implode("\n", [
        '0 // left',
        '4 16 0 0 0 1 0 0 1 1 0 0 1 0',
        '2 24 5 0 0 6 0 0',
        '0 // right',
        '4 16 1 0 0 2 0 0 2 1 0 1 1 0',
    ]));

    expect($lines[0])->toBe('0 // left')
        ->and(canonicalPolygons([$lines[1]]))->toBe(['4 16 0 0 0 2 0 0 2 1 0 0 1 0'])
        ->and(array_slice($lines, 2))->toBe(['2 24 5 0 0 6 0 0', '0 // right']);
});

it('keeps outline vertices when the file references subfiles', function (string $reference) {
    $body = [$reference, '4 16 0 0 0 1 0 0 1 1 0 0 1 0', '4 16 1 0 0 2 0 0 2 1 0 1 1 0'];

    expect(optimizedBodyLines(implode("\n", $body)))->toBe($body);
})->with([
    'a type 1 line' => '1 16 5 0 0 1 0 0 0 1 0 0 0 1 stud.dat',
    'a textured type 1 line' => '0 !: 1 16 5 0 0 1 0 0 0 1 0 0 0 1 stud.dat',
]);

it('still removes interior vertices when the file references subfiles', function () {
    $reference = '1 16 5 0 0 1 0 0 0 1 0 0 0 1 stud.dat';

    $lines = optimizedBodyLines(implode("\n", [
        $reference,
        '3 16 0 0 0 2 0 0 1 1 0',
        '3 16 2 0 0 2 2 0 1 1 0',
        '3 16 2 2 0 0 2 0 1 1 0',
        '3 16 0 2 0 0 0 0 1 1 0',
    ]));

    expect(canonicalPolygons($lines))->toBe(canonicalPolygons([$reference, '4 16 0 0 0 2 0 0 2 2 0 0 2 0']));
});

it('optimizes texmap fallback geometry within its fallback section', function () {
    $lines = optimizedBodyLines(implode("\n", [
        '4 16 -1 0 0 0 0 0 0 1 0 -1 1 0',
        '0 !TEXMAP START PLANAR 0 0 0 1 0 0 0 1 0 test.png',
        '0 !: 4 16 0 0 0 2 0 0 2 1 0 0 1 0',
        '0 !TEXMAP FALLBACK',
        '4 16 0 0 0 1 0 0 1 1 0 0 1 0',
        '4 16 1 0 0 2 0 0 2 1 0 1 1 0',
        '0 !TEXMAP END',
    ]));

    expect(array_slice($lines, 0, 4))->toBe([
        '4 16 -1 0 0 0 0 0 0 1 0 -1 1 0',
        '0 !TEXMAP START PLANAR 0 0 0 1 0 0 0 1 0 test.png',
        '0 !: 4 16 0 0 0 2 0 0 2 1 0 0 1 0',
        '0 !TEXMAP FALLBACK',
    ])
        ->and(canonicalPolygons([$lines[4]]))->toBe(['4 16 0 0 0 2 0 0 2 1 0 0 1 0'])
        ->and(array_slice($lines, 5))->toBe(['0 !TEXMAP END']);
});

it('leaves polygons that cannot join an area unchanged', function (array $body) {
    expect(optimizedBodyLines(implode("\n", $body)))->toBe($body);
})->with([
    'a single quad' => [['4 16 0 0 0 1 0 0 1 1 0 0 1 0']],
    'different colours' => [['4 16 0 0 0 1 0 0 1 1 0 0 1 0', '4 4 1 0 0 2 0 0 2 1 0 1 1 0']],
    'folded at a right angle' => [['4 16 0 0 0 1 0 0 1 1 0 0 1 0', '4 16 1 0 0 1 0 1 1 1 1 1 1 0']],
    'opposite winding' => [['4 16 0 0 0 1 0 0 1 1 0 0 1 0', '4 16 1 0 0 1 1 0 2 1 0 2 0 0']],
    'beyond the plane distance' => [['4 16 0 0 0 1 0 0 1 1 0 0 1 0', '4 16 1 0 0 2 0 0.002 2 1 0 1 1 0']],
    'split by an edge line' => [['4 16 0 0 0 1 0 0 1 1 0 0 1 0', '4 16 1 0 0 2 0 0 2 1 0 1 1 0', '2 24 1 0 0 1 1 0']],
    'texmap geometry' => [[
        '0 !TEXMAP START PLANAR 0 0 0 1 0 0 0 1 0 test.png',
        '4 16 0 0 0 1 0 0 1 1 0 0 1 0',
        '4 16 1 0 0 2 0 0 2 1 0 1 1 0',
        '0 !TEXMAP END',
    ]],
    'different clip states' => [[
        '4 16 0 0 0 1 0 0 1 1 0 0 1 0',
        '0 BFC NOCLIP',
        '4 16 1 0 0 2 0 0 2 1 0 1 1 0',
    ]],
]);

it('removes polygons that others of the same colour cover', function (array $body, array $expected) {
    expect(canonicalPolygons(optimizedBodyLines(implode("\n", $body))))->toBe(canonicalPolygons($expected));
})->with([
    'an exact duplicate' => [
        ['4 16 0 0 0 1 0 0 1 1 0 0 1 0', '4 16 0 0 0 1 0 0 1 1 0 0 1 0'],
        ['4 16 0 0 0 1 0 0 1 1 0 0 1 0'],
    ],
    'a polygon inside another' => [
        ['3 16 1 1 0 2 1 0 2 2 0', '4 16 0 0 0 3 0 0 3 3 0 0 3 0'],
        ['4 16 0 0 0 3 0 0 3 3 0 0 3 0'],
    ],
    'a polygon covered by two together' => [
        ['4 16 .5 0 0 1.5 0 0 1.5 1 0 .5 1 0', '4 16 0 0 0 1 0 0 1 1 0 0 1 0', '4 16 1 0 0 2 0 0 2 1 0 1 1 0'],
        ['4 16 0 0 0 2 0 0 2 1 0 0 1 0'],
    ],
]);

it('unites two polygons of the same colour that overlap in part', function () {
    $lines = optimizedBodyLines(implode("\n", [
        '4 16 0 0 0 2 0 0 2 2 0 0 2 0',
        '4 16 1 1 0 3 1 0 3 3 0 1 3 0',
    ]));

    // 4 + 4 less the shared 1: the area only comes to 7 if nothing overlaps
    $area = array_sum(array_map(function (string $line): float {
        $points = array_chunk(array_map(floatval(...), array_slice(explode(' ', $line), 2)), 3);
        $count = count($points);

        return array_sum(array_map(
            fn (int $i): float => ($points[$i][0] * $points[($i + 1) % $count][1] - $points[($i + 1) % $count][0] * $points[$i][1]) / 2,
            array_keys($points),
        ));
    }, $lines));

    expect($area)->toEqualWithDelta(7.0, 1e-9)
        ->and(implode("\n", $lines))->toContain('2 1 0')->toContain('1 2 0')->not->toContain('2 2 0')
        ->and(OPTIMIZER_TEST_HEADER . implode("\n", $lines))->toHaveCheckResult(true, 'ValidLines');
});

it('leaves overlapping polygons unchanged', function (array $body) {
    expect(optimizedBodyLines(implode("\n", $body)))->toBe($body);
})->with([
    'in different colours' => [['4 16 0 0 0 3 0 0 3 3 0 0 3 0', '4 4 1 1 0 2 1 0 2 2 0 1 2 0']],
    'facing opposite ways' => [['4 16 0 0 0 3 0 0 3 3 0 0 3 0', '4 16 1 2 0 2 2 0 2 1 0 1 1 0']],
    'in different planes' => [['4 16 0 0 0 3 0 0 3 3 0 0 3 0', '4 16 1 1 .01 2 1 .01 2 2 .01 1 2 .01']],
    'crossing an edge another colour uses' => [[
        '4 16 0 0 0 2 0 0 2 2 0 0 2 0',
        '4 16 1 1 0 3 1 0 3 3 0 1 3 0',
        '4 4 2 0 0 4 0 0 4 2 0 2 2 0',
    ]],
]);

it('keeps a covered polygon\'s vertex on a seam with another colour', function () {
    $lines = optimizedBodyLines(implode("\n", [
        '3 16 1 0 0 1.5 1 0 .5 1 0',
        '4 16 0 0 0 2 0 0 2 2 0 0 2 0',
        '3 4 1 0 0 0 -1 0 2 -1 0',
    ]));

    expect(canonicalPolygons($lines))->toBe(canonicalPolygons([
        '4 16 2 2 0 0 2 0 1 0 0 2 0 0',
        '3 16 0 2 0 0 0 0 1 0 0',
        '3 4 1 0 0 0 -1 0 2 -1 0',
    ]));
});
