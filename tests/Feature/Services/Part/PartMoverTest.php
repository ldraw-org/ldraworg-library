<?php

use App\Enums\PartCategory;
use App\Enums\PartType;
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

it('refuses to move an official part onto the name of another official part', function () {
    Queue::fake();
    $part = Part::factory()->official()->create(['filename' => 'parts/3001.dat', 'type' => PartType::Part, 'category' => PartCategory::Brick]);
    $other = Part::factory()->official()->create(['filename' => 'parts/3002.dat', 'type' => PartType::Part, 'category' => PartCategory::Brick]);

    expect(fn () => app(PartMover::class)->moveOfficialPart($part, '3002.dat', User::factory()->create()))
        ->toThrow(Exception::class, 'Part of name parts/3002.dat already exists');

    expect($other->fresh()->unofficial_part_id)->toBeNull()
        ->and(Part::unofficial()->count())->toBe(0);
});
