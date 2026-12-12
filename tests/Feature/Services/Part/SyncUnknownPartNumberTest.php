<?php

use App\Enums\License;
use App\Enums\PartCategory;
use App\Enums\PartType;
use App\Models\Part\Part;
use App\Models\Part\UnknownPartNumber;
use App\Models\User;
use App\Services\Part\PartMover;
use App\Services\Part\Writer;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

function writeUnknownNumberPart(string $filename, User $author): Part
{
    return app(Writer::class)->createOrUpdate([
        'filename' => $filename,
        'description' => 'Test Part',
        'category' => PartCategory::Brick,
        'type' => PartType::Part,
        'user_id' => $author->id,
        'license' => License::CC_BY_4,
        'bfc' => 'CCW',
        'missing_parts' => [],
    ], '4 16 0 0 0 0 1 0 1 1 0 1 0 0');
}

it('links a written part to its unknown number and reserves the number for its author', function () {
    $author = User::factory()->create();

    $part = writeUnknownNumberPart('parts/u9001p01.dat', $author);

    expect($part->unknown_part_number)
        ->number->toBe(9001)
        ->user_id->toBe($author->id);
});

it('links a written part to a number reserved by someone else without taking it over', function () {
    $holder = User::factory()->create();
    $reservation = UnknownPartNumber::create(['number' => 9001, 'user_id' => $holder->id]);

    $part = writeUnknownNumberPart('parts/u9001.dat', User::factory()->create());

    expect($part->unknown_part_number_id)->toBe($reservation->id)
        ->and($reservation->fresh()->user_id)->toBe($holder->id);
});

it('does not link parts without an unknown number in the parts folder', function (string $filename) {
    $part = writeUnknownNumberPart($filename, User::factory()->create());

    expect($part->unknown_part_number_id)->toBeNull()
        ->and(UnknownPartNumber::count())->toBe(0);
})->with([
    'numbered part' => 'parts/3001.dat',
    'subpart' => 'parts/s/u9001s01.dat',
]);

it('relinks a renamed part to the unknown number of its new name', function (string $from, string $to, ?int $number) {
    Queue::fake();
    $part = writeUnknownNumberPart($from, User::factory()->create());

    app(PartMover::class)->moveUnofficialPart($part, newName: $to);

    expect($part->fresh()->unknown_part_number?->number)->toBe($number);
})->with([
    'away from a number' => ['parts/u9001.dat', '3001.dat', null],
    'onto a number' => ['parts/3001.dat', 'u9002.dat', 9002],
    'between numbers' => ['parts/u9001.dat', 'u9002.dat', 9002],
]);

it('names a number with four digits', function () {
    $reservation = UnknownPartNumber::create(['number' => 245, 'user_id' => User::factory()->create()->id]);

    expect($reservation->name)->toBe('u0245');
});

it('refuses to reserve a number twice', function () {
    UnknownPartNumber::create(['number' => 9001, 'user_id' => User::factory()->create()->id]);

    expect(fn () => UnknownPartNumber::create(['number' => 9001, 'user_id' => User::factory()->create()->id]))
        ->toThrow(UniqueConstraintViolationException::class);
});
