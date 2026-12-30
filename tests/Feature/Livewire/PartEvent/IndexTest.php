<?php

use App\Enums\EventType;
use App\Livewire\PartEvent\Index;
use App\Models\Part\Part;
use App\Models\Part\PartEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function activityEvent(Part $part, string $createdAt): PartEvent
{
    return PartEvent::create([
        'part_id' => $part->id,
        'user_id' => $part->user_id,
        'event_type' => EventType::Comment,
        'created_at' => $createdAt,
    ]);
}

it('ignores a page size in the url that is not offered', function (string $pageSize) {
    $part = Part::factory()->create();
    foreach (range(1, 26) as $i) {
        activityEvent($part, '2026-01-01 00:00:00');
    }

    $page = Livewire::withQueryParams(['tableRecordsPerPage' => $pageSize])->test(Index::class);

    expect($page->instance()->getTableRecords()->count())->toBe(25);
})->with(['all', '5000']);

it('uses an offered page size from the url', function () {
    $part = Part::factory()->create();
    foreach (range(1, 11) as $i) {
        activityEvent($part, '2026-01-01 00:00:00');
    }

    $page = Livewire::withQueryParams(['tableRecordsPerPage' => '10'])->test(Index::class);

    expect($page->instance()->getTableRecords()->count())->toBe(10);
});

it('shows events from the start date until now', function () {
    $part = Part::factory()->create();
    $before = activityEvent($part, '2026-01-09 23:59:59');
    $onDate = activityEvent($part, '2026-01-10 00:00:00');
    $after = activityEvent($part, '2026-01-12 12:00:00');

    Livewire::test(Index::class)
        ->filterTable('created_at', ['created_from' => '2026-01-10'])
        ->assertCanSeeTableRecords([$onDate, $after])
        ->assertCanNotSeeTableRecords([$before]);
});

it('starts the date filter at midnight in the timezone of the user', function () {
    $part = Part::factory()->create();
    $before = activityEvent($part, '2026-01-10 04:59:59');
    $onDate = activityEvent($part, '2026-01-10 05:00:00');

    $this->actingAs(User::factory()->create(['timezone' => 'America/New_York']));

    Livewire::test(Index::class)
        ->filterTable('created_at', ['created_from' => '2026-01-10'])
        ->assertCanSeeTableRecords([$onDate])
        ->assertCanNotSeeTableRecords([$before]);
});

it('lists the newest event first when events share a timestamp', function () {
    $part = Part::factory()->create();
    $first = activityEvent($part, '2026-01-10 00:00:00');
    $second = activityEvent($part, '2026-01-10 00:00:00');

    Livewire::test(Index::class)->assertCanSeeTableRecords([$second, $first], inOrder: true);
});
