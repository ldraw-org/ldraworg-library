<?php

use App\Services\SearchNormalizer;

it('normalizes a search', function (string $search, string $expected) {
    expect(SearchNormalizer::booleanMode($search))->toBe($expected);
})->with([
    'words' => ['brick plate', '+brick* +plate*'],
    'phrase' => ['"Charles The Great"', '+"charles the great"'],
    'dimensions' => ['brick 2 x 2', '+brick* +2x2*'],
    'joined dimensions' => ['2X2', '+2x2*'],
    'three dimensions' => ['2 x 2 x 1', '+2x2x1*'],
    'joined three dimensions' => ['2x2x1', '+2x2x1*'],
    'dimensions in a phrase' => ['"Brick  2 x  2 x  1"', '+"brick 2x2x1"'],
    'decimal dimensions' => ['2 x 2 x 1.667', '+2x2x1p667*'],
    'decimal' => ['1.2', '+1p2*'],
    'hyphen in a filename' => ['973-a', '+973da*'],
    'hyphen in a word' => ['X-Wing', '+xdwing*'],
    'hyphen in a phrase' => ['"Set 375-2"', '+"set 375d2"'],
    'hyphen in an excluded word' => ['-t-shirt brick', '-tdshirt* +brick*'],
    'trailing hyphen' => ['brick-', '+brick*'],
    'separate hyphen' => ['brick - plate', '+brick* +plate*'],
    'excluded word' => ['brick -round', '+brick* -round*'],
    'excluded dimensions' => ['brick -2 x 2', '+brick* -2x2*'],
    'excluded three dimensions' => ['brick -2x2x1', '+brick* -2x2x1*'],
    'four dimensions' => ['1x2x3x4', '+1x2x3x4*'],
    'excluded phrase' => ['brick -"with Stud"', '+brick* -"with stud"'],
    'excluded dimension phrase' => ['brick -"2 x 2"', '+brick* -"2x2"'],
    'required phrase' => ['+"with stud"', '+"with stud"'],
    'any of a group' => ['(foo bar)', '+(foo bar)'],
    'excluded group' => ['brick -(foo bar)', '+brick* -(foo bar)'],
    'unclosed group' => ['3001 (Dark Bluish Gray', '+3001* +dark* +bluish* +gray*'],
    'unopened group' => ['foo bar) brick', '+foo* +bar* +brick*'],
    'nested group' => ['(foo (bar baz))', '+foo* +(bar baz)'],
    'operators in a group' => ['(foo "bar @baz~)', '+(foo bar baz)'],
    'filename' => ['3001.dat', '+"3001 dat"'],
    'apostrophe' => ["Pharaoh's", '+pharaohs*'],
    'x between words' => ['brick x plate', '+brick* +plate*'],
    'too short' => ['brick 2 -2 "2" -"2" 12 ab', '+brick*'],
    'only symbols' => ['" + -', ''],
    'empty' => ['  ', ''],
]);

it('finds the required text of a search', function (string $search, array $expected) {
    expect(SearchNormalizer::requiredText($search))->toBe($expected);
})->with([
    'words' => ['Brick 2 x 2', ['brick', '2x2']],
    'excluded and group' => ['brick -round (foo bar)', ['brick']],
    'phrase' => ['"Brick  2 x  2 x  1"', ['brick 2x2x1']],
]);

it('finds the file name a search could be', function (string $search, ?string $expected) {
    expect(SearchNormalizer::fileName($search))->toBe($expected);
})->with([
    'number' => ['3001', '3001'],
    'path' => ['parts\\s\\3001s01.dat', '3001s01.dat'],
    'two words' => ['brick 2x2', null],
    'phrase' => ['"3001"', null],
    'excluded' => ['-3001', null],
    'empty' => [' ', null],
]);

it('prepares text for the index', function (?string $text, string $expected) {
    expect(SearchNormalizer::indexText($text))->toBe($expected);
})->with([
    'dimensions' => ['Brick  2 x  2', 'Brick 2x2'],
    'three dimensions' => ['Brick  2 x  2 x  1 with Curved Bottom', 'Brick 2x2x1 with Curved Bottom'],
    'decimal dimension' => ['Cocoon  4 x  4 x  1.667', 'Cocoon 4x4x1p667'],
    'description prefix' => ['~_Brick  1 x  2', 'Brick 1x2'],
    'decimal first' => ['Sticker  1.0 x  5.8 with', 'Sticker 1p0x5p8 with'],
    'decimal' => ['Radius 1.2 LDU', 'Radius 1p2 LDU'],
    'hyphen in a word' => ['Set 375-2 X-Wing Half-Round', 'Set 375d2 XdWing HalfdRound'],
    'separate hyphen' => ['Stud - Non-3D', 'Stud - Nond3D'],
    'filename' => ['Moved to 3001.dat', 'Moved to 3001.dat'],
    'null' => [null, ''],
]);
