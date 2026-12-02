<?php

use App\Models\LdrawColour;
use App\Services\Check\CheckMessage;
use App\Services\Check\Enums\PartError;
use App\Services\Check\PartChecker;
use App\Services\Check\PartChecks\NoIdenticalLines;
use App\Services\Check\PartChecks\ValidLines;
use App\Services\Check\PartFixer;
use App\Services\Parser\ParsedPartCollection;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    LdrawColour::factory()->create(['code' => '16']);
    LdrawColour::factory()->create(['code' => '24']);
});

const FIXER_TEST_HEADER = "0 Test\n0 Name: 123.dat\n0 BFC CERTIFY CCW\n";

/**
 * @return list<string> the fixed body lines
 */
function fixedBodyLines(string $body): array
{
    $fixed = app(PartFixer::class)->fix(FIXER_TEST_HEADER . $body);

    return array_slice(explode("\r\n", rtrim($fixed, "\r\n")), 3);
}

it('fixes the line', function (string $line, array $expected) {
    expect(fixedBodyLines($line))->toBe($expected)
        ->and(FIXER_TEST_HEADER . implode("\n", $expected))->toHaveCheckResult(true, 'ValidLines');
})->with([
    'decimal precision, trailing and leading zeros' => [
        '3 16 0.123456 1.10 01 0 1 0 -1 0 1.0',
        ['3 16 0.12346 1.1 1 0 1 0 -1 0 1.0'],
    ],
    'rounds to negative zero' => ['3 16 -0.0000001 0 0 0 1 0 -1 0 0', ['3 16 0 0 0 0 1 0 -1 0 0']],
    'leading zero on colour' => ['3 016 1 0 0 0 1 0 -1 0 0', ['3 16 1 0 0 0 1 0 -1 0 0']],
    'type 2 colour' => ['2 16 1 0 0 0 1 0', ['2 24 1 0 0 0 1 0']],
    'type 5 colour' => ['5 16 0 1 0 0 -1 0 1 0 0 -1 0 0', ['5 24 0 1 0 0 -1 0 1 0 0 -1 0 0']],
    'type 1 colour 24' => ['1 24 0 0 0 1 0 0 0 1 0 0 0 1 test.dat', ['1 16 0 0 0 1 0 0 0 1 0 0 0 1 test.dat']],
    'type 3 colour 24' => ['3 24 1 0 0 0 1 0 -1 0 0', ['3 16 1 0 0 0 1 0 -1 0 0']],
    'type 4 colour 24' => ['4 24 1 1 0 1 -1 0 -1 -1 0 -1 1 0', ['4 16 1 1 0 1 -1 0 -1 -1 0 -1 1 0']],
    'quad with repeated vertex 2' => ['4 16 1 1 0 1 1 0 -1 -1 0 -1 1 0', ['3 16 1 1 0 -1 -1 0 -1 1 0']],
    'quad with repeated first and last vertex' => ['4 16 1 1 0 1 -1 0 -1 -1 0 1 1 0', ['3 16 1 -1 0 -1 -1 0 1 1 0']],
    'quad with a straight vertex' => ['4 16 1 0 0 0 -0.0001 0 -1 0 0 0 1 0', ['3 16 1 0 0 -1 0 0 0 1 0']],
    'quad with a spike vertex' => ['4 16 -0.001 0 0 0 15 0 0.001 0 0 0 -0.01 0', ['3 16 -0.001 0 0 0.001 0 0 0 -0.01 0']],
    'bowtie with edges 1-2 and 3-4 crossing, reordered 1423' => ['4 16 -1 -1 0 1 1 0 -1 1 0 1 -1 0', ['4 16 -1 -1 0 1 -1 0 1 1 0 -1 1 0']],
    'bowtie with edges 2-3 and 4-1 crossing, reordered 1243' => ['4 16 -1 -1 0 -1 1 0 1 -1 0 1 1 0', ['4 16 -1 -1 0 -1 1 0 1 1 0 1 -1 0']],
    'concave at vertex 1, split along 1-3' => [
        '4 16 0 0.5 0 1 0 0 0 1 0 -1 0 0',
        ['3 16 0 0.5 0 1 0 0 0 1 0', '3 16 0 0.5 0 0 1 0 -1 0 0'],
    ],
    'concave at vertex 3, split along 1-3' => [
        '4 16 1 0 0 0 1 0 0.5 0 0 0 -1 0',
        ['3 16 1 0 0 0 1 0 0.5 0 0', '3 16 1 0 0 0.5 0 0 0 -1 0'],
    ],
    'concave at vertex 2, split along 2-4' => [
        '4 16 1 0 0 0 -0.5 0 -1 0 0 0 -1 0',
        ['3 16 0 -0.5 0 -1 0 0 0 -1 0', '3 16 0 -0.5 0 0 -1 0 1 0 0'],
    ],
    'concave at vertex 4, split along 2-4' => [
        '4 16 1 0 0 0 1 0 -1 0 0 0 0.5 0',
        ['3 16 0 1 0 -1 0 0 0 0.5 0', '3 16 0 1 0 0 0.5 0 1 0 0'],
    ],
    // Normals meet at 36.87° split along 2-4 and 35.26° along 1-3
    'non-coplanar quad, split along 2-4 for the larger angle' => [
        '4 16 1 1 0 1 -1 0 -1 -1 0 -1 1 1',
        ['3 16 1 -1 0 -1 -1 0 -1 1 1', '3 16 1 -1 0 -1 1 1 1 1 0'],
    ],
    // Normals meet at 36.87° split along 1-3 and 35.26° along 2-4
    'non-coplanar quad, split along 1-3 for the larger angle' => [
        '4 16 1 1 0 1 -1 0 -1 -1 1 -1 1 0',
        ['3 16 1 1 0 1 -1 0 -1 -1 1', '3 16 1 1 0 -1 -1 1 -1 1 0'],
    ],
    'texmap fallback geometry keeps its prefix' => ['0 !: 2 16 1 0 0 0 1 0', ['0 !: 2 24 1 0 0 0 1 0']],
]);

it('removes identical lines, keeping the first', function (array $lines, array $expected) {
    expect(fixedBodyLines(implode("\n", $lines)))->toBe($expected)
        ->and(FIXER_TEST_HEADER . implode("\n", $expected))->toHaveCheckResult(true, 'NoIdenticalLines');
})->with([
    'repeated twice, among other lines' => [
        ['2 24 0 0 0 1 0 0', '0 // Edges', '2 24 1 0 0 0 0 0', '2 24 0 0 0 0 1 0', '2 24 0 0 0 1 0 0'],
        ['2 24 0 0 0 1 0 0', '0 // Edges', '2 24 0 0 0 0 1 0'],
    ],
    'repeat with another fixable error' => [
        ['3 16 0 0 0 1 0 0 0 1 0', '3 24 0 1.00 0 0 0 0 1 0 0'],
        ['3 16 0 0 0 1 0 0 0 1 0'],
    ],
    'first line with another fixable error' => [
        ['2 16 0 0 0 1 0 0', '2 24 0 0 0 1 0 0'],
        ['2 24 0 0 0 1 0 0'],
    ],
    'identical once another fix rounds them' => [
        ['2 24 0 0 0 1 0 0.12346', '2 24 0 0 0 1 0 0.123456'],
        ['2 24 0 0 0 1 0 0.12346'],
    ],
    'texmap geometry' => [
        ['0 !: 3 16 0 0 0 1 0 0 0 1 0', '0 !: 3 16 0 0 0 1 0 0 0 1 0'],
        ['0 !: 3 16 0 0 0 1 0 0 0 1 0'],
    ],
]);

it('reports identical lines as fixable', function () {
    $line = '2 24 0 0 0 1 0 0';
    $messages = app(PartChecker::class)
        ->runSingle(NoIdenticalLines::class, new ParsedPartCollection(FIXER_TEST_HEADER . "{$line}\n{$line}"));

    expect($messages)->toHaveCount(1)
        ->and(app(PartFixer::class)->isFixable($messages->first()))->toBeTrue();
});

it('leaves errors without a safe fix alone', function (string $line) {
    expect(fixedBodyLines($line))->toBe([$line]);
})->with([
    'colour not in LDConfig' => ['3 30000 1 0 0 0 1 0 -1 0 0'],
    'quad with opposite corners meeting' => ['4 16 1 1 0 1 -1 0 1 1 0 -1 1 0'],
    'degenerate triangle' => ['3 16 0 0 0 0 0 0 1 1 0'],
    'degenerate edge line' => ['2 24 0 0 1.234 0 0 1.234'],
]);

it('keeps fixing until a fix stops exposing new errors', function () {
    // Uncrossing this bowtie leaves a non-coplanar quad, which the next pass splits
    $lines = fixedBodyLines('4 16 -1 -1 0 -1 1 0 1 -1 0 1 1 1');

    expect($lines)->toHaveCount(2)
        ->each->toStartWith('3 16 ')
        ->and(FIXER_TEST_HEADER . implode("\n", $lines))->toHaveCheckResult(true, 'ValidLines');
});

it('replaces only the fixed lines of a file', function () {
    $fixed = app(PartFixer::class)->fix(FIXER_TEST_HEADER . "2 16 1 0 0 0 1 0\n\n1 16 0 0 0 1 0 0 0 1 0 0 0 1 stud.dat\n2 16 0 0 0 0 1 0\n");

    expect($fixed)->toBe(
        "0 Test\r\n0 Name: 123.dat\r\n0 BFC CERTIFY CCW\r\n2 24 1 0 0 0 1 0\r\n\r\n1 16 0 0 0 1 0 0 0 1 0 0 0 1 stud.dat\r\n2 24 0 0 0 0 1 0\r\n"
    );
});

it('reports only the errors it can fix as fixable', function () {
    $text = FIXER_TEST_HEADER . implode("\n", [
        '3 16 0.123456 0 0 0 1 0 -1 0 0',
        '3 30000 1 0 0 0 1 0 -1 0 0',
        '4 16 1 1 0 1 -1 0 1 1 0 -1 1 0',
    ]);
    $fixer = app(PartFixer::class);

    $fixability = app(PartChecker::class)
        ->runSingle(ValidLines::class, new ParsedPartCollection($text))
        ->mapWithKeys(fn (CheckMessage $message): array => [$message->check->value => $fixer->isFixable($message)])
        ->all();

    expect($fixability)->toBe([
        PartError::DecimalPrecision->value => true,
        PartError::InvalidLineColor->value => false,
        PartError::IdenticalPoints->value => false,
    ]);
});
