<?php

use App\Models\Part\Part;
use App\Models\Part\PartBody;
use App\Models\Part\PartRelease;
use App\Services\Part\Release\PartReleaser;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('refuses to change the body of an official part outside a release', function (Closure $change) {
    $part = Part::factory()->official()->withBody('0 original')->create(['filename' => 'parts/3001.dat']);

    expect(fn () => $change($part))
        ->toThrow(LogicException::class, 'The body of official part parts/3001.dat can only be changed by a release');

    expect($part->fresh()->body->body)->toBe('0 original');
})->with([
    'setBody' => [fn (Part $part) => $part->setBody('0 changed')],
    'setBodyQuietly' => [fn (Part $part) => $part->setBodyQuietly('0 changed')],
    'body model' => [fn (Part $part) => PartBody::firstWhere('part_id', $part->id)->update(['body' => '0 changed'])],
]);

it('lets an unofficial part body be changed', function () {
    $part = Part::factory()->unofficial()->withBody('0 original')->create();

    $part->setBody('0 changed');

    expect($part->fresh()->body->body)->toBe('0 changed');
});

it('updates the official body when a fix is released', function () {
    $official = Part::factory()->official()->withBody('0 original')->withFix()->create(['filename' => 'parts/3001.dat']);
    $official->unofficial_part->setBody('0 fixed');

    invade(app(PartReleaser::class))->releaseFix($official->unofficial_part->fresh(), PartRelease::factory()->create());

    expect($official->fresh()->body->body)->toBe('0 fixed');
});

it('allows a part only one body', function () {
    $part = Part::factory()->unofficial()->withBody('0 original')->create();

    expect(fn () => PartBody::factory()->create(['part_id' => $part->id]))
        ->toThrow(UniqueConstraintViolationException::class);
});
