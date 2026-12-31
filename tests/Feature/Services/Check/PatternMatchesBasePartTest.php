<?php

use App\Enums\PartCategory;
use App\Enums\PartType;
use App\Jobs\CheckPart;
use App\Jobs\UpdateParentParts;
use App\Models\Part\Part;
use App\Services\Check\CheckMessage;
use App\Services\Check\Enums\PartWarning;
use App\Services\Check\PartChecker;
use App\Services\Check\PartChecks\PatternMatchesBasePart;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

const PLAIN_FACE = '4 16 0 0 0 40 0 0 40 24 0 0 24 0';

/**
 * @param list<Part> $subparts
 */
function geometryPart(string $filename, string $body, array $subparts = [], bool $official = false, array $attributes = []): Part
{
    $factory = $official ? Part::factory()->official() : Part::factory()->unofficial();
    $part = $factory->withBody($body)->createQuietly([
        'filename' => $filename,
        'description' => 'Brick  1 x  2',
        'type' => str_starts_with($filename, 'parts/s/') ? PartType::Subpart : PartType::Part,
        'category' => PartCategory::Brick,
        ...$attributes,
    ]);
    $part->subparts()->attach(collect($subparts)->pluck('id'));

    return $part;
}

function patternOf(Part $base, string $body, array $subparts = [], bool $official = false, array $attributes = []): Part
{
    return geometryPart('parts/3004p01.dat', $body, $subparts, $official, [
        'is_pattern' => true,
        'base_part_id' => $base->id,
        ...$attributes,
    ]);
}

it('accepts the same surface', function (string $body) {
    $pattern = patternOf(geometryPart('parts/3004.dat', PLAIN_FACE, official: true), $body);

    expect($pattern)->toHaveCheckResult(true, 'PatternMatchesBasePart');
})->with([
    'in other colours' => '4 4 0 0 0 40 0 0 40 24 0 0 24 0',
    'facing the other way' => '4 16 0 24 0 40 24 0 40 0 0 0 0 0',
    'split into triangles' => "3 16 0 0 0 40 0 0 40 24 0\n3 4 0 0 0 40 24 0 0 24 0",
    'around a printed area' => "4 0 10 5 0 20 5 0 20 15 0 10 15 0\n4 16 0 0 0 40 0 0 20 5 0 10 5 0\n"
        . "4 16 40 0 0 40 24 0 20 15 0 20 5 0\n4 16 40 24 0 0 24 0 10 15 0 20 15 0\n4 16 0 24 0 0 0 0 10 5 0 10 15 0",
    'within rounding' => '4 16 0 0 0.01 40 0 0 40 24 0 0 24.01 0',
    'with overlapping polygons' => PLAIN_FACE . "\n4 4 10 5 0 20 5 0 20 15 0 10 15 0",
]);

it('warns about a different surface', function (string $body, string $message) {
    $pattern = patternOf(geometryPart('parts/3004.dat', PLAIN_FACE, official: true), $body);

    $messages = app(PartChecker::class)->runSingle(PatternMatchesBasePart::class, $pattern);

    expect($messages->map(fn (CheckMessage $m): string => $m->message())->all())
        ->toBe(["Geometry differs from base part 3004.dat: {$message}"]);
    expect($messages->hasHoldableIssues())->toBeFalse();
})->with([
    'missing area' => ['4 16 0 0 0 30 0 0 30 24 0 0 24 0', '240 square LDU missing, largest difference near 33.3 16 0'],
    'extra area' => [PLAIN_FACE . "\n4 16 40 0 0 50 0 0 50 24 0 40 24 0", '240 square LDU extra, largest difference near 43.3 16 0'],
    'moved surface' => ['4 16 0 0 1 40 0 1 40 24 1 0 24 1', '960 square LDU missing, 960 square LDU extra, largest difference near 26.7 8 0'],
    'slightly moved surface' => ['4 16 0 0 0.05 40 0 0.05 40 24 0.05 0 24 0.05', 'surfaces are up to 0.1 LDU apart near 26.7 8 0'],
]);

it('resolves nested, transformed subfiles', function () {
    $face = geometryPart('parts/s/3004s02.dat', '4 16 0 0 0 1 0 0 1 1 0 0 1 0', official: true);
    // Scaled to 40 x 24, then moved to z = 5 with x mirrored
    $nested = geometryPart('parts/s/3004s01.dat', '1 16 0 0 0 40 0 0 0 24 0 0 0 1 s\3004s02.dat', [$face], official: true);
    $base = geometryPart('parts/3004.dat', '4 16 0 0 5 -40 0 5 -40 24 5 0 24 5', official: true);
    $pattern = patternOf($base, '1 16 0 0 5 -1 0 0 0 1 0 0 0 1 s\3004s01.dat', [$nested]);

    expect($pattern)->toHaveCheckResult(true, 'PatternMatchesBasePart');
});

it('compares an unofficial pattern to the unofficial fix of its base part and an official one to the official base part', function (bool $official, bool $matches) {
    $base = geometryPart('parts/3004.dat', PLAIN_FACE, official: true);
    $fix = geometryPart('parts/3004.dat', '4 16 0 0 9 40 0 9 40 24 9 0 24 9');
    $base->unofficial_part()->associate($fix)->saveQuietly();

    expect(patternOf($base, PLAIN_FACE, official: $official))
        ->toHaveCheckResult($matches ? true : PartWarning::WarningBasePartMismatch, 'PatternMatchesBasePart');
})->with([
    'official' => [true, true],
    'unofficial' => [false, false],
]);

it('skips what cannot be compared', function (string $filename, string $body, array $attributes, array $baseAttributes) {
    $base = geometryPart('parts/3004.dat', PLAIN_FACE, official: true, attributes: $baseAttributes);
    $pattern = patternOf($base, $body, attributes: ['filename' => $filename, ...$attributes]);

    expect($pattern)->toHaveCheckResult(true, 'PatternMatchesBasePart');
})->with([
    'missing subfile' => ['parts/3004p01.dat', '1 16 0 0 0 1 0 0 0 1 0 0 0 1 s\missing.dat', [], []],
    'shortcut' => ['parts/3004p01.dat', '', ['type' => PartType::Shortcut], []],
    'moved base part' => ['parts/3004p01.dat', '', [], ['category' => PartCategory::Moved]],
    'pattern on an assembly' => ['parts/3004c01p01.dat', '', [], []],
    'not a pattern' => ['parts/3004c01.dat', '', ['is_pattern' => false], []],
    'no base part' => ['parts/3004p01.dat', '', ['base_part_id' => null], []],
]);

it('rechecks the unofficial patterns of a base part when a subfile only the base part uses changes', function () {
    $subfile = geometryPart('parts/s/3004s01.dat', PLAIN_FACE);
    $base = geometryPart('parts/3004.dat', '1 16 0 0 0 1 0 0 0 1 0 0 0 1 s\3004s01.dat', [$subfile]);
    $pattern = patternOf($base, PLAIN_FACE);
    patternOf($base, PLAIN_FACE, official: true, attributes: ['filename' => 'parts/3004p02.dat']);
    Queue::fake();

    app()->call([new UpdateParentParts($subfile), 'handle']);

    $checked = Queue::pushed(CheckPart::class)
        ->flatMap(fn (CheckPart $job) => (fn () => $this->parts->pluck('id'))->call($job));
    expect($checked->all())->toBe([$pattern->id]);
});
