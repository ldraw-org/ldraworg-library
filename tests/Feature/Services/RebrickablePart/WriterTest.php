<?php

use App\Enums\PartCategory;
use App\Enums\PartType;
use App\Models\Part\Part;
use App\Models\RebrickablePart;
use App\Services\RebrickablePart\Writer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

function linkablePart(string $number): Part
{
    return Part::factory()->unofficial()->createQuietly([
        'filename' => "parts/{$number}.dat",
        'type' => PartType::Part,
        'category' => PartCategory::Brick,
    ]);
}

it('finds the Rebrickable part mapped to the same number first', function () {
    Http::preventStrayRequests();
    RebrickablePart::create(['number' => '2557c03', 'name' => 'Other', 'ldraw' => ['2557c01']]);
    $same = RebrickablePart::create(['number' => '2557c01', 'name' => 'Same', 'ldraw' => ['2557c01']]);

    expect(app(Writer::class)->findForPart(linkablePart('2557c01'))?->id)->toBe($same->id);
});

it('finds the lowest mapped part number, then an unmapped part with the same number', function () {
    Http::preventStrayRequests();
    RebrickablePart::create(['number' => '2335pr0022', 'name' => 'Higher', 'ldraw' => ['2335ps2']]);
    $lowest = RebrickablePart::create(['number' => '11055pr0005', 'name' => 'Lowest', 'ldraw' => ['2335ps2']]);
    RebrickablePart::create(['number' => '2335ps2', 'name' => 'Same number, not mapped', 'ldraw' => []]);
    $unmapped = RebrickablePart::create(['number' => '11153', 'name' => 'Unmapped']);
    $part = linkablePart('2335ps2');

    expect(app(Writer::class)->findForPart($part)?->id)->toBe($lowest->id)
        ->and(app(Writer::class)->findAllForPart($part)->pluck('number')->sort()->values()->all())->toBe(['11055pr0005', '2335pr0022'])
        ->and(app(Writer::class)->findForPart(linkablePart('11153'))?->id)->toBe($unmapped->id);
});

it('ignores local parts', function () {
    Http::preventStrayRequests();
    RebrickablePart::create(['number' => '99999', 'name' => 'Local', 'is_local' => true, 'ldraw' => ['99999']]);

    expect(app(Writer::class)->findForPart(linkablePart('99999')))->toBeNull();
});
