<?php

use App\Jobs\BuildSearchText;
use App\Models\Part\Part;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

it('rebuilds the search text without changing when the part was updated', function () {
    $part = Part::factory()->create([
        'filename' => 'parts/3001-f1.dat',
        'description' => 'Brick  2 x  2 x  1.667',
    ]);
    $part->history()->createQuietly(['user_id' => $part->user_id, 'comment' => 'Resized to 1 x 2 x 3']);
    DB::table('parts')->where('id', $part->id)->update(['updated_at' => '2020-01-01 00:00:00']);

    (new BuildSearchText())->handle();

    expect($part->refresh()->search_text)
        ->toContain('3001df1.dat', 'Brick 2x2 x1p667', 'Resized to 1x2 x3')
        ->and($part->updated_at->toDateString())->toBe('2020-01-01');
});
