<?php

use App\Enums\EventType;
use App\Enums\PartCategory;
use App\Enums\PartType;
use App\Models\Part\Part;
use App\Models\Part\PartEvent;
use App\Models\Part\PartRelease;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function submitEvent(Part $part, bool $initial, string $at): void
{
    PartEvent::create([
        'part_id' => $part->id,
        'user_id' => $part->user_id,
        'event_type' => EventType::Submit,
        'initial_submit' => $initial,
        'created_at' => $at,
    ]);
}

it('lists the newest first submissions of active, unofficial parts-folder parts that are not fixes, at most eight', function () {
    $parts = Part::factory()->unofficial()->count(9)->create(['type' => PartType::Part, 'category' => PartCategory::Brick]);
    $parts->each(fn (Part $part, int $index) => submitEvent($part, true, now()->subDays(20 - $index)->toDateTimeString()));
    $resubmitted = Part::factory()->unofficial()->create(['type' => PartType::Part, 'category' => PartCategory::Brick]);
    submitEvent($resubmitted, false, now()->toDateTimeString());
    $primitive = Part::factory()->unofficial()->create(['type' => PartType::Primitive, 'category' => null, 'filename' => 'p/test.dat']);
    submitEvent($primitive, true, now()->toDateTimeString());
    $official = Part::factory()->official()->create(['type' => PartType::Part, 'category' => PartCategory::Brick]);
    submitEvent($official, true, now()->toDateTimeString());
    $obsolete = Part::factory()->unofficial()->create(['type' => PartType::Part, 'category' => PartCategory::Obsolete]);
    submitEvent($obsolete, true, now()->toDateTimeString());
    $fixed = Part::factory()->official()->withFix()->create(['type' => PartType::Part, 'category' => PartCategory::Brick]);
    $fixed->unofficial_part->update(['type' => PartType::Part, 'category' => PartCategory::Brick]);
    submitEvent($fixed->unofficial_part, true, now()->toDateTimeString());

    $response = $this->getJson(route('api.parts.latest'));

    $response->assertOk()
        ->assertJsonPath('data.*.filename', $parts->reverse()->take(8)->pluck('filename')->values()->all())
        ->assertJsonPath('data.0.url', route('parts.show', $parts->last()));
});

it('lists as many latest parts as the limit asks for', function () {
    $parts = Part::factory()->unofficial()->count(3)->create(['type' => PartType::Part, 'category' => PartCategory::Brick]);
    $parts->each(fn (Part $part, int $index) => submitEvent($part, true, now()->subDays(20 - $index)->toDateTimeString()));

    $this->getJson(route('api.parts.latest', ['limit' => 2]))
        ->assertOk()
        ->assertJsonPath('data.*.filename', $parts->reverse()->take(2)->pluck('filename')->values()->all());
});

it('rejects a latest parts limit outside 1 to 50', function (mixed $limit) {
    $this->getJson(route('api.parts.latest', ['limit' => $limit]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('limit');
})->with([0, 51, 'many']);

it('shares the current part release', function () {
    PartRelease::factory()->create(['name' => '2025-01', 'short' => '2501', 'created_at' => now()->subYear(), 'enabled' => true]);
    $current = PartRelease::factory()->create(['name' => '2026-01', 'short' => '2601', 'created_at' => now(), 'enabled' => true]);

    $response = $this->getJson(route('api.updates.latest'));

    $response->assertOk()
        ->assertJsonPath('data.name', '2026-01')
        ->assertJsonPath('data.zip_download', asset('library/updates/lcad2601.zip'))
        ->assertJsonPath('data.view', route('part-update.view', $current));
});
