<?php

use App\Enums\PartCategory;
use App\Enums\PartType;
use App\Jobs\UpdateZip;
use App\Models\Part\Part;
use App\Models\User;
use App\Services\Part\GenerateHeader;
use App\Services\Part\PartMover;
use App\Services\Part\SyncSubparts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

it('updates the description and header of the moved part that points at a renamed part', function () {
    Queue::fake();
    $target = Part::factory()->unofficial()->create(['filename' => 'parts/1234.dat', 'type' => PartType::Part, 'category' => PartCategory::Brick]);
    $movedTo = Part::factory()->unofficial()->withBody('1 16 0 0 0 1 0 0 0 1 0 0 0 1 1234.dat')->create([
        'filename' => 'parts/9999.dat',
        'type' => PartType::Part,
        'category' => PartCategory::Moved,
        'description' => '~Moved to 1234',
    ]);
    app(SyncSubparts::class)->loadSubparts($movedTo, true);
    app(GenerateHeader::class)->updatePartHeader($movedTo);

    app(PartMover::class)->moveUnofficialPart($target, newName: '5678.dat');

    expect($movedTo->fresh())
        ->description->toBe('~Moved to 5678')
        ->header->toContain('0 ~Moved to 5678')
        ->body->body->toContain('5678.dat');
});

it('writes the new subpart name literally in the parent when it starts with digits', function () {
    Queue::fake();
    $target = Part::factory()->unofficial()->create(['filename' => 'parts/s/73pgts01.dat', 'type' => PartType::Subpart]);
    $parent = Part::factory()->unofficial()->withBody('1 16 0 0 0 1 0 0 0 1 0 0 0 1 s\73pgts01.dat')->create([
        'filename' => 'parts/73pgt.dat', 'type' => PartType::Part, 'category' => PartCategory::Brick,
    ]);
    app(SyncSubparts::class)->loadSubparts($parent, true);

    app(PartMover::class)->moveUnofficialPart($target, newName: '973pgts01.dat');

    expect($parent->fresh()->body->body)->toBe('1 16 0 0 0 1 0 0 0 1 0 0 0 1 s\973pgts01.dat');
});

it('adds the parents whose references were renamed to the unofficial zip', function () {
    Queue::fake();
    $target = brick('parts/1234.dat', official: false);
    $parent = Part::factory()->unofficial()->withBody('1 16 0 0 0 1 0 0 0 1 0 0 0 1 1234.dat')->create([
        'filename' => 'parts/9999.dat', 'type' => PartType::Part, 'category' => PartCategory::Brick,
    ]);
    $unrelated = brick('parts/8888.dat', official: false);
    app(SyncSubparts::class)->loadSubparts($parent, true);

    app(PartMover::class)->moveUnofficialPart($target, newName: '5678.dat');

    Queue::assertPushed(UpdateZip::class, fn (UpdateZip $job) => invade($job)->part->is($parent));
    Queue::assertNotPushed(UpdateZip::class, fn (UpdateZip $job) => invade($job)->part->is($unrelated));
});

it('keeps nothing from an official move whose moved to part fails to save', function () {
    Queue::fake();
    $part = brick('parts/3001.dat', official: true);
    Part::creating(function (Part $created): void {
        if ($created->category === PartCategory::Moved) {
            throw new RuntimeException('Moved to part failed');
        }
    });

    expect(fn () => app(PartMover::class)->moveOfficialPart($part, '3002.dat', User::factory()->create()))
        ->toThrow(RuntimeException::class, 'Moved to part failed');

    expect(Part::unofficial()->count())->toBe(0)
        ->and($part->fresh()->unofficial_part_id)->toBeNull();
});

function brick(string $filename, bool $official): Part
{
    $factory = $official ? Part::factory()->official() : Part::factory()->unofficial();

    return $factory->create(['filename' => $filename, 'type' => PartType::Part, 'category' => PartCategory::Brick]);
}

it('refuses to move an unofficial part onto the name of another unofficial part', function () {
    Queue::fake();
    $part = brick('parts/3001.dat', official: false);
    brick('parts/3002.dat', official: false);

    expect(fn () => app(PartMover::class)->moveUnofficialPart($part, newName: '3002.dat'))
        ->toThrow(Exception::class, 'An unofficial part named parts/3002.dat already exists');

    expect($part->fresh()->filename)->toBe('parts/3001.dat');
});

function brickWithFix(string $filename): array
{
    $official = brick($filename, official: true);
    $fix = brick($filename, official: false);
    $official->unofficial_part()->associate($fix)->save();

    return [$official, $fix];
}

it('unlinks the official part when its unofficial fix is renamed', function () {
    Queue::fake();
    [$official, $fix] = brickWithFix('parts/3001.dat');

    app(PartMover::class)->moveUnofficialPart($fix, newName: '3002.dat');

    expect($fix->fresh()->filename)->toBe('parts/3002.dat')
        ->and($official->fresh())->filename->toBe('parts/3001.dat')->unofficial_part_id->toBeNull();
});

it('moves the fix link to the official part of the new name when a fix is renamed onto it', function () {
    Queue::fake();
    [$oldOfficial, $fix] = brickWithFix('parts/3001.dat');
    $newOfficial = brick('parts/3002.dat', official: true);

    app(PartMover::class)->moveUnofficialPart($fix, newName: '3002.dat');

    expect($oldOfficial->fresh()->unofficial_part_id)->toBeNull()
        ->and($newOfficial->fresh()->unofficial_part_id)->toBe($fix->id);
});

it('links the official part of the new name when an unofficial part is moved onto it', function () {
    Queue::fake();
    $part = brick('parts/3001.dat', official: false);
    $official = brick('parts/3002.dat', official: true);

    app(PartMover::class)->moveUnofficialPart($part, newName: '3002.dat');

    expect($part->fresh()->filename)->toBe('parts/3002.dat')
        ->and($official->fresh()->unofficial_part_id)->toBe($part->id);
});

it('replaces a moved official part with a moved to part that references a new copy', function () {
    Queue::fake();
    $part = brick('parts/3001.dat', official: true);

    $newParts = app(PartMover::class)->moveOfficialPart($part, '3002.dat', User::factory()->create());

    [$copy, $movedTo] = $newParts->all();
    expect($copy)->filename->toBe('parts/3002.dat')->isUnofficial()->toBeTrue()
        ->and($movedTo)->filename->toBe('parts/3001.dat')->category->toBe(PartCategory::Moved)
        ->and($movedTo->body->body)->toContain('3002.dat')
        ->and($part->fresh())->filename->toBe('parts/3001.dat')->unofficial_part_id->toBe($movedTo->id);
});

it('refuses to move an official part that already has an unofficial part of its name', function () {
    Queue::fake();
    $part = Part::factory()->official()->withFix()->create(['filename' => 'parts/3001.dat', 'type' => PartType::Part, 'category' => PartCategory::Brick]);

    expect(fn () => app(PartMover::class)->moveOfficialPart($part, '3002.dat', User::factory()->create()))
        ->toThrow(Exception::class, 'An unofficial part named parts/3001.dat already exists');

    expect(Part::unofficial()->count())->toBe(1);
});

it('points the moved to part at the existing unofficial part of the new name without copying', function () {
    Queue::fake();
    $part = brick('parts/3001.dat', official: true);
    $existing = brick('parts/3002.dat', official: false);

    $newParts = app(PartMover::class)->moveOfficialPart($part, '3002.dat', User::factory()->create());

    expect($newParts)->toHaveCount(1)
        ->and($newParts->first())->filename->toBe('parts/3001.dat')->category->toBe(PartCategory::Moved)
        ->and($newParts->first()->subparts->modelKeys())->toBe([$existing->id])
        ->and(Part::unofficial()->count())->toBe(2);
});

it('refuses to move an official part onto the name of another official part', function () {
    Queue::fake();
    $part = brick('parts/3001.dat', official: true);
    $other = brick('parts/3002.dat', official: true);

    expect(fn () => app(PartMover::class)->moveOfficialPart($part, '3002.dat', User::factory()->create()))
        ->toThrow(Exception::class, 'An official part named parts/3002.dat already exists');

    expect($other->fresh()->unofficial_part_id)->toBeNull()
        ->and(Part::unofficial()->count())->toBe(0);
});
