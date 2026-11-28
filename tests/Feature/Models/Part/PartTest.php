<?php

use App\Enums\PartStatus;
use App\Models\Part\Part;
use App\Services\Part\SyncSubparts;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('orders parts by status in workflow order rather than alphabetically', function () {
    foreach ([PartStatus::ErrorsFound, PartStatus::Certified, PartStatus::Needs2MoreVotes, PartStatus::AwaitingAdminReview, PartStatus::Needs1MoreVote] as $status) {
        Part::factory()->create(['part_status' => $status]);
    }

    $ascending = Part::query()->orderByStatus()->pluck('part_status')->all();
    $descending = Part::query()->orderByStatus('desc')->pluck('part_status')->all();

    expect($ascending)->toBe([
        PartStatus::Certified,
        PartStatus::AwaitingAdminReview,
        PartStatus::Needs1MoreVote,
        PartStatus::Needs2MoreVotes,
        PartStatus::ErrorsFound,
    ])->and($descending)->toBe(array_reverse($ascending));
});

it('finds the parts waiting on a missing file by its filename', function (string $reference, string $filename) {
    $waiting = Part::factory()->unofficial()->withBody("1 16 0 0 0 1 0 0 0 1 0 0 0 1 {$reference}")->create();
    $waiting->refresh();
    app(SyncSubparts::class)->loadSubparts($waiting, true);

    expect(Part::unofficial()->waitingOn($filename)->pluck('id')->all())->toBe([$waiting->id]);
})->with([
    'part' => ['3001.dat', 'parts/3001.dat'],
    'subpart' => ['s\\3001s01.dat', 'parts/s/3001s01.dat'],
    'primitive' => ['48\\4-4cyli.dat', 'p/48/4-4cyli.dat'],
    'texture' => ['3001p01.png', 'parts/textures/3001p01.png'],
]);
