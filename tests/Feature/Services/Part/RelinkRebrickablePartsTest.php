<?php

use App\Enums\PartCategory;
use App\Enums\PartType;
use App\Jobs\RebuildUnofficialZip;
use App\Jobs\UpdateRebrickable;
use App\Jobs\UpdateZip;
use App\Models\Part\Part;
use App\Models\RebrickablePart;
use App\Services\Part\RebrickableSync;
use App\Services\Part\RelinkRebrickableParts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    Queue::fake([RebuildUnofficialZip::class, UpdateZip::class]);
});

function relinkPart(string $number, ?RebrickablePart $linked = null, bool $official = true, PartCategory $category = PartCategory::Minifig, bool $manual = false): Part
{
    $factory = Part::factory()->withRebrickablePart($linked, $manual);
    $factory = $official ? $factory->official() : $factory->unofficial();

    return $factory->createQuietly([
        'filename' => "parts/{$number}.dat",
        'description' => "Part {$number}",
        'type' => PartType::Part,
        'category' => $category,
    ]);
}

function keywordsOf(Part $part): array
{
    return $part->fresh()->keywords->pluck('keyword')->sort()->values()->all();
}

it('relinks an official part to a corrected mapping, updates its keywords and marks it a minor edit', function () {
    $old = RebrickablePart::create(['number' => '11778pr0002', 'name' => 'Wrong', 'bricklink' => ['11778pb02'], 'ldraw' => []]);
    $new = RebrickablePart::create(['number' => '11777pr0002', 'name' => 'Right', 'bricklink' => ['11777pb02'], 'ldraw' => ['11777p02']]);
    $part = relinkPart('11777p02', $old);
    $part->setKeywords(['Rebrickable 11778pr0002', 'Bricklink 11778pb02']);

    $count = app(RelinkRebrickableParts::class)->handle([]);

    $part->refresh();
    expect($count)->toBe(1)
        ->and($part->rebrickable_part_id)->toBe($new->id)
        ->and(keywordsOf($part))->toBe(['Bricklink 11777pb02', 'Rebrickable 11777pr0002'])
        ->and($part->has_minor_edit)->toBeTrue()
        ->and($part->header)->toContain('Rebrickable 11777pr0002');
});

it('links an unlinked official part', function () {
    $rb = RebrickablePart::create(['number' => '3729', 'name' => 'Brick', 'ldraw' => ['3729']]);
    $part = relinkPart('3729');

    app(RelinkRebrickableParts::class)->handle([]);

    $part->refresh();
    expect($part->rebrickable_part_id)->toBe($rb->id)
        ->and($part->has_minor_edit)->toBeFalse();
});

it('re-syncs parts whose external ids changed, marking a minor edit only when keywords change', function () {
    $changed = RebrickablePart::create(['number' => '3001pr0001', 'name' => 'Changed', 'bricklink' => ['3001pb002'], 'ldraw' => ['3001p01']]);
    $same = RebrickablePart::create(['number' => '3002pr0001', 'name' => 'Same', 'bricklink' => ['3002pb001'], 'ldraw' => ['3002p01']]);
    $changedPart = relinkPart('3001p01', $changed);
    $changedPart->setKeywords(['Rebrickable 3001pr0001', 'Bricklink 3001pb001']);
    $samePart = relinkPart('3002p01', $same);
    $samePart->setKeywords(['Rebrickable 3002pr0001', 'Bricklink 3002pb001']);

    $count = app(RelinkRebrickableParts::class)->handle([$changed->id, $same->id]);

    expect($count)->toBe(2)
        ->and(keywordsOf($changedPart))->toBe(['Bricklink 3001pb002', 'Rebrickable 3001pr0001'])
        ->and($changedPart->fresh()->has_minor_edit)->toBeTrue()
        ->and($samePart->fresh()->has_minor_edit)->toBeFalse();
});

it('leaves correctly linked, unmatched and unlinked sticker parts alone', function () {
    $rb = RebrickablePart::create(['number' => '3003', 'name' => 'Brick', 'bricklink' => ['3003b'], 'ldraw' => ['3003']]);
    $correct = relinkPart('3003', $rb);
    $correct->setKeywords(['Bricklink 3003b']);
    $old = RebrickablePart::create(['number' => '98138pr0008', 'name' => 'Old link']);
    $unmatched = relinkPart('10238', $old);
    $sticker = relinkPart('973s01', category: PartCategory::Sticker);
    $updatedAt = $correct->fresh()->updated_at;

    $count = app(RelinkRebrickableParts::class)->handle([]);

    expect($count)->toBe(0)
        ->and($correct->fresh()->has_minor_edit)->toBeFalse()
        ->and($correct->fresh()->updated_at)->toEqual($updatedAt)
        ->and($unmatched->fresh()->rebrickable_part_id)->toBe($old->id)
        ->and($sticker->fresh()->rebrickable_part_id)->toBeNull()
        ->and(RebrickablePart::where('is_local', true)->exists())->toBeFalse();
});

it('moves stickers off local sheets once the real sheet is added', function () {
    $local = RebrickablePart::create(['number' => 'u-004402', 'name' => 'Local', 'rb_part_category_id' => 58, 'is_local' => true]);
    $localFormed = RebrickablePart::create(['number' => 'u-4106993a-', 'name' => 'Local', 'rb_part_category_id' => 58, 'is_local' => true]);
    $sheet = RebrickablePart::create(['number' => '4402', 'name' => 'Sheet', 'rb_part_category_id' => 58]);
    $byElement = RebrickablePart::create(['number' => '71469', 'name' => 'Sheet', 'rb_part_category_id' => 58, 'element' => '4106993']);
    $sticker = relinkPart('004402a', $local, category: PartCategory::Sticker);
    $fSticker = relinkPart('4106993a-f1', $localFormed, category: PartCategory::Sticker);

    $count = app(RelinkRebrickableParts::class)->handle([]);

    expect($count)->toBe(2)
        ->and($sticker->fresh()->rebrickable_part_id)->toBe($sheet->id)
        ->and($fSticker->fresh()->rebrickable_part_id)->toBe($byElement->id);
});

it('keeps stickers on their local sheet while no real sheet matches', function () {
    $local = RebrickablePart::create(['number' => 'u-191905', 'name' => 'Local', 'rb_part_category_id' => 58, 'is_local' => true]);
    RebrickablePart::create(['number' => '191906', 'name' => 'Other sheet', 'rb_part_category_id' => 58]);
    $sticker = relinkPart('191905a', $local, category: PartCategory::Sticker);

    app(RelinkRebrickableParts::class)->handle([]);

    expect($sticker->fresh()->rebrickable_part_id)->toBe($local->id);
});

it('re-syncs unofficial parts without marking them minor edits', function () {
    $rb = RebrickablePart::create(['number' => '4000pr0001', 'name' => 'Print', 'bricklink' => ['4000pb01'], 'ldraw' => ['4000p01']]);
    $part = relinkPart('4000p01', official: false);

    app(RelinkRebrickableParts::class)->handle([]);

    $part->refresh();
    expect($part->rebrickable_part_id)->toBe($rb->id)
        ->and(keywordsOf($part))->toBe(['Bricklink 4000pb01', 'Rebrickable 4000pr0001'])
        ->and($part->has_minor_edit)->toBeFalse();
});

function linkIds(Part $part): array
{
    return $part->fresh()->rebrickable_parts
        ->mapWithKeys(fn (RebrickablePart $rbPart): array => [$rbPart->number => (bool) $rbPart->pivot->is_manual])
        ->sortKeys()
        ->all();
}

it('links every Rebrickable part the downloads map to the part, preferring the one with its number', function () {
    $variant = RebrickablePart::create(['number' => '3001a', 'name' => 'Variant', 'ldraw' => ['3001']]);
    $same = RebrickablePart::create(['number' => '3001', 'name' => 'Brick', 'ldraw' => ['3001']]);
    $part = relinkPart('3001', $variant);

    app(RelinkRebrickableParts::class)->handle([]);

    expect(linkIds($part))->toBe(['3001' => false, '3001a' => false])
        ->and($part->fresh()->rebrickable_part_id)->toBe($same->id);
});

it('keeps links added by hand beside the download links', function () {
    $mapped = RebrickablePart::create(['number' => '973pr0997', 'name' => 'Mapped', 'ldraw' => ['973p997']]);
    $manual = RebrickablePart::create(['number' => '973pr9997', 'name' => 'Chosen']);
    $part = relinkPart('973p997', $mapped);
    $part->rebrickable_parts()->attach($manual->id, ['is_manual' => true]);

    $count = app(RelinkRebrickableParts::class)->handle([]);

    expect($count)->toBe(0)
        ->and(linkIds($part))->toBe(['973pr0997' => false, '973pr9997' => true])
        ->and($part->fresh()->rebrickable_part_id)->toBe($mapped->id);
});

it('takes over a link added by hand once the downloads map its Rebrickable part', function (string $mappedTo, array $links) {
    $manual = RebrickablePart::create(['number' => '973pr9996', 'name' => 'Chosen']);
    $part = relinkPart('973p996', $manual, manual: true);
    $manual->update(['ldraw' => [$mappedTo]]);

    app(RelinkRebrickableParts::class)->handle([]);

    expect(linkIds($part))->toBe($links);
})->with([
    'to this part' => ['973p996', ['973pr9996' => false]],
    'to another part' => ['973p995', []],
]);

it('keeps the preferred part picked by hand until it is unlinked', function () {
    $mapped = RebrickablePart::create(['number' => '973pr0994', 'name' => 'Mapped', 'ldraw' => ['973p994'], 'bricklink' => ['973pb0994']]);
    $manual = RebrickablePart::create(['number' => '973pr9994', 'name' => 'Chosen', 'bricklink' => ['973pb9994']]);
    $part = relinkPart('973p994', $mapped);
    $part->rebrickable_parts()->attach($manual->id, ['is_manual' => true]);
    $part->update(['rebrickable_part_id' => $manual->id, 'rebrickable_part_preferred_manual' => true]);

    expect(app(RelinkRebrickableParts::class)->handle([]))->toBe(0);

    $manual->update(['ldraw' => ['973p993']]);
    app(RelinkRebrickableParts::class)->handle([]);

    expect($part->fresh())
        ->rebrickable_part_id->toBe($mapped->id)
        ->rebrickable_part_preferred_manual->toBeFalse()
        ->and(keywordsOf($part))->toBe(['Bricklink 973pb0994', 'Rebrickable 973pr0994']);
});

it('keeps a sticker sheet added by hand when only a local placeholder matches', function () {
    $sheet = RebrickablePart::create(['number' => '191907', 'name' => 'Chosen sheet', 'rb_part_category_id' => 58]);
    $sticker = relinkPart('191905a', $sheet, category: PartCategory::Sticker, manual: true);

    app(RelinkRebrickableParts::class)->handle([$sheet->id]);

    expect(linkIds($sticker))->toBe(['191907' => true])
        ->and($sticker->fresh()->rebrickable_part_id)->toBe($sheet->id);
});

it('marks a part linked only to moulded in colours as a colour combination', function (string $description, string $expected) {
    $rb = RebrickablePart::create(['number' => '35660pat0001', 'name' => 'Cap', 'ldraw' => ['35660p01']]);
    $part = relinkPart('35660p01', $rb);
    $part->update(['description' => $description]);
    $part->setKeywords(['Set 41100']);
    $relinker = app(RelinkRebrickableParts::class);

    expect($relinker->handle([]))->toBe(1);

    $part->refresh();
    expect($part->description)->toBe($expected)
        ->and(keywordsOf($part))->toBe(['Colour Combination', 'Rebrickable 35660pat0001', 'Set 41100'])
        ->and($part->has_minor_edit)->toBeTrue()
        ->and($part->header)->toStartWith("0 {$expected}\n")->toContain('Colour Combination')
        ->and($relinker->handle([]))->toBe(0);
})->with([
    'ending in Pattern' => ['Hair with Red Cap Pattern', 'Hair with Red Cap'],
    'with a note after Pattern' => ['Hair with Red Cap Pattern (Needs Work)', 'Hair with Red Cap (Needs Work)'],
    'without Pattern' => ['Hair with Red Cap', 'Hair with Red Cap'],
    'with Pattern elsewhere' => ['Hair Pattern Cap', 'Hair Pattern Cap'],
]);

it('leaves a part with any other Rebrickable link a pattern', function (array $numbers) {
    $rbParts = collect($numbers)->map(fn (string $number) => RebrickablePart::create(['number' => $number, 'name' => $number, 'ldraw' => ['25128p02']]));
    $part = relinkPart('25128p02', $rbParts->first());
    $part->update(['description' => 'Baby Body with Elephant Pattern']);

    app(RelinkRebrickableParts::class)->handle($rbParts->pluck('id')->all());

    expect($part->fresh()->description)->toBe('Baby Body with Elephant Pattern')
        ->and(keywordsOf($part))->not->toContain('Colour Combination');
})->with([
    'a print' => [['25128pr0001']],
    'a print on moulded in colours' => [['25128pat0001pr0001']],
    'moulded in colours and a plain part' => [['25128pat0001', '25128']],
]);

it('marks an official colour combination only when official parts may be updated', function () {
    $rb = RebrickablePart::create(['number' => '35660pat0001', 'name' => 'Cap', 'ldraw' => ['35660p01']]);
    $official = relinkPart('35660p01', $rb);
    $official->update(['description' => 'Hair with Red Cap Pattern']);
    $unofficial = relinkPart('35660p01', $rb, official: false);
    $unofficial->update(['description' => 'Hair with Red Cap Pattern']);
    $sync = app(RebrickableSync::class);

    $sync->syncRebrickablePart($official->fresh());
    $sync->syncRebrickablePart($unofficial->fresh());

    expect($official->fresh()->description)->toBe('Hair with Red Cap Pattern')
        ->and($unofficial->fresh()->description)->toBe('Hair with Red Cap')
        ->and($unofficial->fresh()->has_minor_edit)->toBeFalse();
});

/**
 * @param array<int, int|string> $numbers
 * @return array<int, array{number: string, year: int, pieces: int}>
 */
function firstSets(array $numbers): array
{
    return array_map(fn (int|string $number): array => ['number' => (string) $number, 'year' => 1990, 'pieces' => 100 - (int) $number], $numbers);
}

function patternInSets(array $numbers, bool $official = false, array $attributes = []): Part
{
    $rb = RebrickablePart::create(['number' => '3001pr0001', 'name' => 'Print', 'ldraw' => ['3001p01'], 'first_sets' => firstSets($numbers)]);
    $part = relinkPart('3001p01', $rb, $official);
    $part->update(['is_pattern' => true, 'description' => 'Brick with Logo Pattern', ...$attributes]);

    return $part;
}

function setKeywordsOf(Part $part): array
{
    return array_values(array_filter(keywordsOf($part), fn (string $keyword): bool => str_starts_with($keyword, 'Set ')));
}

it('replaces set and CMF keywords with the sets Rebrickable lists', function () {
    $part = patternInSets([11, 12]);
    $part->setKeywords(['set 11', 'Set 900', 'CMF Series 4', 'Logo']);
    $relinker = app(RelinkRebrickableParts::class);

    expect($relinker->handle([]))->toBe(1)
        ->and(keywordsOf($part))->toBe(['Logo', 'Rebrickable 3001pr0001', 'Set 11', 'Set 12'])
        ->and($part->fresh()->header)->toContain('Set 12')
        ->and($relinker->handle([]))->toBe(0);

    $part->rebrickable_part->update(['first_sets' => firstSets([12])]);
    $relinker->handle([]);

    expect(setKeywordsOf($part))->toBe(['Set 12']);
});

it('keeps set and CMF keywords while Rebrickable lists no sets', function () {
    $part = patternInSets([]);
    $part->setKeywords(['CMF', 'Set 900']);

    app(RelinkRebrickableParts::class)->handle($part->rebrickable_parts->modelKeys());

    expect(keywordsOf($part))->toBe(['CMF', 'Rebrickable 3001pr0001', 'Set 900']);
});

it('takes the ten earliest sets of every Rebrickable part tied to a pattern', function () {
    $part = patternInSets([11, 13, ...range(15, 22)]);
    $second = RebrickablePart::create(['number' => '3001pr0002', 'name' => 'Print', 'ldraw' => ['3001p01'], 'first_sets' => firstSets([11, 12])]);
    $part->rebrickable_parts()->attach($second->id, ['is_manual' => false]);

    expect($part->fresh()->rebrickableSetKeywords()->all())
        ->toBe(['Set 11', 'Set 12', 'Set 13', 'Set 15', 'Set 16', 'Set 17', 'Set 18', 'Set 19', 'Set 20', 'Set 21']);
});

it('adds set keywords to an official part only when it is already a minor edit', function (bool $hasMinorEdit, array $expected) {
    $part = patternInSets([11], official: true, attributes: ['has_minor_edit' => $hasMinorEdit]);
    $part->setKeywords(['Rebrickable 3001pr0001']);

    app(RelinkRebrickableParts::class)->handle([]);

    expect(setKeywordsOf($part))->toBe($expected)
        ->and($part->fresh()->has_minor_edit)->toBe($hasMinorEdit);
})->with([
    'minor edit' => [true, ['Set 11']],
    'unchanged' => [false, []],
]);

it('adds no set keywords to parts that belong to no particular set', function (array $attributes, array $keywords) {
    $part = patternInSets([11], attributes: $attributes);
    $part->setKeywords($keywords);

    app(RelinkRebrickableParts::class)->handle($part->rebrickable_parts->modelKeys());

    expect(setKeywordsOf($part))->toBe([]);
})->with([
    'not a pattern' => [['is_pattern' => false], []],
    'shortcut' => [['type' => PartType::Shortcut], []],
    'colour combination' => [[], ['Colour Combination']],
]);

it('adds the sets of the sheet to a sticker', function () {
    $sheet = RebrickablePart::create(['number' => '191905', 'name' => 'Sheet', 'rb_part_category_id' => 58, 'first_sets' => firstSets([11])]);
    $sticker = relinkPart('191905a', $sheet, official: false, category: PartCategory::Sticker);

    app(RelinkRebrickableParts::class)->handle([]);

    expect(setKeywordsOf($sticker))->toBe(['Set 11']);
});

it('ignores the sets of a plain Rebrickable part shared by several patterns', function () {
    $door = RebrickablePart::create(['number' => '801', 'name' => 'Door', 'ldraw' => ['801ap01', '801ap02'], 'first_sets' => firstSets([11])]);
    $part = relinkPart('801ap01', $door, official: false);
    $part->update(['is_pattern' => true]);

    app(RelinkRebrickableParts::class)->handle([$door->id]);

    expect(setKeywordsOf($part))->toBe([]);
});

it('rebuilds the unofficial zip once after relinking several unofficial parts', function () {
    foreach (['11001', '11002'] as $number) {
        RebrickablePart::create(['number' => "{$number}pr0001", 'name' => 'Part', 'ldraw' => [$number]]);
        relinkPart($number, official: false);
    }

    app(RelinkRebrickableParts::class)->handle([]);

    Queue::assertPushed(RebuildUnofficialZip::class, 1);
    Queue::assertNotPushed(UpdateZip::class);
});

it('leaves the unofficial zip alone when only official parts are relinked', function () {
    RebrickablePart::create(['number' => '11001pr0001', 'name' => 'Part', 'ldraw' => ['11001']]);
    relinkPart('11001');

    app(RelinkRebrickableParts::class)->handle([]);

    Queue::assertNotPushed(RebuildUnofficialZip::class);
});

it('updates only the part in the unofficial zip when one part is synced, and only if its header changes', function () {
    RebrickablePart::create(['number' => '11001pr0001', 'name' => 'Part', 'ldraw' => ['11001']]);
    $part = relinkPart('11001', official: false);

    UpdateRebrickable::dispatchSync($part->fresh());
    UpdateRebrickable::dispatchSync($part->fresh());

    Queue::assertPushed(UpdateZip::class, 1);
    Queue::assertNotPushed(RebuildUnofficialZip::class);
});
