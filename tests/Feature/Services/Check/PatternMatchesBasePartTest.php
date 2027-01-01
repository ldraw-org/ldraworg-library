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
    'missing area' => ['4 16 0 0 0 30 0 0 30 24 0 0 24 0', '240 square LDU missing'],
    'extra area' => [PLAIN_FACE . "\n4 16 40 0 0 50 0 0 50 24 0 40 24 0", '240 square LDU extra'],
    'moved surface' => ['4 16 0 0 1 40 0 1 40 24 1 0 24 1', '960 square LDU missing, 960 square LDU extra'],
    'slightly moved surface' => ['4 16 0 0 0.05 40 0 0.05 40 24 0.05 0 24 0.05', 'surfaces are up to 0.1 LDU apart'],
]);

it('lists the files that differ with the line of the largest face in each', function () {
    $header = "0 Brick  1 x  2\n0 Name: test.dat\n\n0 BFC CERTIFY CCW";
    $subfile = geometryPart('parts/s/3004s01.dat', "0 // Small, then large\n4 16 0 0 0 1 0 0 1 1 0 0 1 0\n4 16 0 2 0 9 2 0 9 9 0 0 9 0", official: true, attributes: ['header' => $header]);
    $base = geometryPart('parts/3004.dat', PLAIN_FACE . "\n1 16 0 0 30 1 0 0 0 1 0 0 0 1 s\\3004s01.dat", [$subfile], official: true);
    $pattern = patternOf($base, PLAIN_FACE . "\n\n3 4 0 0 50 4.5 0 50 0 4 50", attributes: ['header' => $header]);

    $message = app(PartChecker::class)->runSingle(PatternMatchesBasePart::class, $pattern)->first();

    expect(explode("\n", $message->text))->toBe([
        'Only in the base part: 64 square LDU in s\3004s01.dat, largest from line 8, placed at 4 16 0 2 30 9 2 30 9 9 30 0 9 30',
        'Only in this part: 9 square LDU in 3004p01.dat, largest from line 8, placed at 3 16 0 0 50 4.5 0 50 0 4 50',
    ]);
    expect(explode("\r\n", $pattern->get())[7])->toBe('3 4 0 0 50 4.5 0 50 0 4 50')
        ->and(explode("\r\n", $subfile->get())[7])->toBe('4 16 0 2 0 9 2 0 9 9 0 0 9 0');
});

it('names the files that use a primitive rather than the primitive', function () {
    $primitive = geometryPart('p/rect.dat', '4 16 0 0 0 1 0 0 1 1 0 0 1 0', official: true, attributes: ['type' => PartType::Primitive]);
    $nested = geometryPart('p/box.dat', '1 16 0 0 0 1 0 0 0 1 0 0 0 1 rect.dat', [$primitive], official: true, attributes: ['type' => PartType::Primitive]);
    $subpart = geometryPart('parts/s/3004p01a.dat', "0 // Comment\n1 16 0 0 50 3 0 0 0 3 0 0 0 1 box.dat", [$nested]);
    $pattern = patternOf(
        geometryPart('parts/3004.dat', PLAIN_FACE, official: true),
        PLAIN_FACE . "\n1 16 0 0 60 2 0 0 0 2 0 0 0 1 rect.dat\n1 16 0 0 0 1 0 0 0 1 0 0 0 1 s\\3004p01a.dat",
        [$subpart, $primitive]
    );

    $message = app(PartChecker::class)->runSingle(PatternMatchesBasePart::class, $pattern)->first();

    // An empty header and a blank line come before the body
    expect(explode("\n", $message->text))->toBe([
        'Only in this part: 9 square LDU in s\3004p01a.dat, largest from line 4, placed at 4 16 0 0 50 3 0 50 3 3 50 0 3 50',
        'Only in this part: 4 square LDU in 3004p01.dat, largest from line 4, placed at 4 16 0 0 60 2 0 60 2 2 60 0 2 60',
    ]);
});

it('drops the point from stored warnings', function (string $stored, string $expected) {
    $message = Part::factory()->unofficial()->createQuietly()->check_messages()
        ->create(['check' => PartWarning::WarningBasePartMismatch, 'value' => $stored]);

    (require database_path('migrations/2026_12_31_120000_drop_point_from_base_part_mismatch_warnings.php'))->up();

    expect($message->fresh()->value)->toBe($expected);
})->with([
    'areas' => ['576 square LDU missing, 2.5 square LDU extra, largest difference near -11.4 14 10', '576 square LDU missing, 2.5 square LDU extra'],
    'minor' => ['surfaces are up to 0.1 LDU apart near -8.8 0.2 9.3', 'surfaces are up to 0.1 LDU apart'],
    'already without one' => ['576 square LDU missing', '576 square LDU missing'],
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

it('accepts a long face that is not quite flat, whichever corner comes first', function (string $body) {
    // The first edge is short and rises 0.001 out of the face's plane
    $base = geometryPart('parts/3004.dat', "3 16 0 0 0 0.02 0 0.001 200 100 0\n3 16 0 0 0 200 100 0 0 100 0", official: true);

    expect(patternOf($base, $body))->toHaveCheckResult(true, 'PatternMatchesBasePart');
})->with([
    'short edge first' => '4 16 0 0 0 0.02 0 0.001 200 100 0 0 100 0',
    'long edge first' => '4 16 200 100 0 0 100 0 0 0 0 0.02 0 0.001',
]);

it('compares large parts that nest shared subfiles differently in little memory', function () {
    $rows = fn (string $line, int $count): string => implode("\n", array_map(fn (int $i): string => sprintf($line, $i), range(1, $count)));
    $detail = geometryPart('parts/s/3004s01.dat', $rows('4 16 0 %1$d 0 1 %1$d 0 1 %1$d 1 0 %1$d 1', 200), official: true);
    $group = geometryPart('parts/s/3004s02.dat', $rows('1 16 %d 0 0 1 0 0 0 1 0 0 0 1 s\3004s01.dat', 150), [$detail], official: true);
    $wrapper = geometryPart('parts/s/3004s03.dat', '1 16 0 0 0 1 0 0 0 1 0 0 0 1 s\3004s02.dat', [$group], official: true);
    $base = geometryPart('parts/3004.dat', '1 16 0 0 0 1 0 0 0 1 0 0 0 1 s\3004s02.dat', [$group], official: true);
    // The extra face leaves something to look for among all of the base part's polygons
    $pattern = patternOf($base, "1 16 0 0 0 1 0 0 0 1 0 0 0 1 s\\3004s03.dat\n4 16 0 0 50 40 0 50 40 24 50 0 24 50", [$wrapper]);
    memory_reset_peak_usage();
    $before = memory_get_usage();

    expect($pattern)->toHaveCheckResult(PartWarning::WarningBasePartMismatch, 'PatternMatchesBasePart');
    expect((memory_get_peak_usage() - $before) / 1024 ** 2)->toBeLessThan(10);
});
