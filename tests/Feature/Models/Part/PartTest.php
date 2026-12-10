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

it('orders parts by how well they match a search', function (string $search, array $parts, array $expected) {
    foreach ($parts as $filename => [$description, $history]) {
        $part = Part::factory()->create(['filename' => $filename, 'description' => $description]);
        if (!is_null($history)) {
            $part->history()->createQuietly(['user_id' => $part->user_id, 'comment' => $history]);
        }
        $part->setSearchText();
    }

    expect(Part::query()->orderBySearchRelevance($search)->pluck('filename')->all())->toBe($expected);
})->with([
    'part number' => [
        '3001',
        [
            'parts/30018.dat' => ['Belville Bathtub  6 x 12', null],
            'parts/73200.dat' => ['Minifig Hips', 'Used in set 3001'],
            'parts/3001p01.dat' => ['Brick  2 x  4 with Pattern', null],
            'parts/3001.dat' => ['Brick  2 x  4', null],
        ],
        ['parts/3001.dat', 'parts/3001p01.dat', 'parts/30018.dat', 'parts/73200.dat'],
    ],
    'description' => [
        'brick 2x2',
        [
            'parts/3003p01.dat' => ['Brick  2 x  2 with Pattern', null],
            'parts/3068.dat' => ['Tile  2 x  2', 'Was a brick'],
            'parts/87580.dat' => ['Plate  2 x  2 Corner Brick', null],
            'parts/3003.dat' => ['Brick  2 x  2', null],
            'parts/30145.dat' => ['~_Brick  2 x  2 x  3', null],
        ],
        ['parts/3003.dat', 'parts/30145.dat', 'parts/3003p01.dat', 'parts/87580.dat', 'parts/3068.dat'],
    ],
]);
