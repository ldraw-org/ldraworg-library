<?php

use App\Enums\PartCategory;
use App\Enums\PartType;
use App\Enums\Permission;
use App\Enums\PreviewRotation;
use App\Jobs\GeneratePartImage;
use App\Jobs\UpdateRebrickable;
use App\Jobs\UpdateZip;
use App\Livewire\Part\Show;
use App\Models\Part\Part;
use App\Models\Part\PartEvent;
use App\Models\Part\PartHistory;
use App\Models\RebrickablePart;
use App\Models\User;
use App\Services\Part\HeaderEdit;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

uses(RefreshDatabase::class);

/**
 * The edit form's data for a part, as EditHeaderAction fills it, with the given changes.
 *
 * @param  array<string, mixed>  $changes
 * @return array<string, mixed>
 */
function headerEditData(Part $part, array $changes): array
{
    $data = app(HeaderEdit::class)->setupHeaderData($part, [
        'description' => $part->description,
        'category' => $part->category?->value,
        'type' => $part->type->value,
        'type_qualifier' => $part->type_qualifier?->value,
        'cmdline' => $part->cmdline,
    ]);
    $data['preview_rotation'] = $part->preview;

    return array_merge($data, $changes);
}

it('saves the regenerated header with the edit', function () {
    Queue::fake();
    Auth::login(User::factory()->create());
    $part = Part::factory()->unofficial()->create(['type' => PartType::Part, 'category' => PartCategory::Brick, 'description' => 'Brick  1 x  2']);

    app(HeaderEdit::class)->storeHeaderData($part, headerEditData($part, ['description' => 'Brick  1 x  3', 'help' => "  \n ", 'cmdline' => '  ']));

    expect($part->fresh())
        ->header->toContain('0 Brick  1 x  3')
        ->help->toBeNull()
        ->cmdline->toBeNull();
});

it('keeps the category from the dropdown when the description changes', function () {
    Queue::fake();
    Auth::login(User::factory()->create());
    $part = Part::factory()->unofficial()->create(['type' => PartType::Part, 'category' => PartCategory::Brick, 'description' => 'Brick  1 x  2']);

    app(HeaderEdit::class)->storeHeaderData($part, headerEditData($part, ['description' => 'Plate  1 x  2']));

    expect($part->fresh()->category)->toBe(PartCategory::Brick);
    expect(PartEvent::where('part_id', $part->id)->sole()->header_changes['new'])->not->toHaveKey('category');
});

it('sets the category from the dropdown and logs the original as the old value', function () {
    Queue::fake();
    Auth::login(User::factory()->create());
    $part = Part::factory()->unofficial()->create(['type' => PartType::Part, 'category' => PartCategory::Brick, 'description' => 'Brick  1 x  2']);

    app(HeaderEdit::class)->storeHeaderData($part, headerEditData($part, ['description' => 'Plate  1 x  2', 'category' => PartCategory::Tile->value]));

    expect($part->fresh()->category)->toBe(PartCategory::Tile);
    expect(PartEvent::where('part_id', $part->id)->sole()->header_changes)
        ->old->category->toBe('Brick')
        ->new->category->toBe('Tile');
});

it('leaves unchanged history and external site keywords untouched', function () {
    Queue::fake();
    Auth::login(User::factory()->create());
    $rebrickablePart = RebrickablePart::create(['number' => '3001', 'name' => 'Brick 2 x 4', 'ldraw' => ['3001']]);
    $part = Part::factory()->unofficial()->create(['type' => PartType::Part, 'category' => PartCategory::Brick, 'description' => 'Brick  2 x  4', 'rebrickable_part_id' => $rebrickablePart->id]);
    $part->setKeywords(['Rebrickable 3001', 'Foo']);
    PartHistory::factory()->for($part)->create(['created_at' => '2024-01-01', 'comment' => 'Fixed  the  studs']);
    $part->load('keywords', 'history');

    $data = headerEditData($part, ['description' => 'Brick  2 x  4 Modified']);
    app(HeaderEdit::class)->storeHeaderData($part, $data);

    expect($data['keywords'])->toBe('Foo');
    expect($part->fresh()->keywords->pluck('keyword')->sort()->values()->all())->toBe(['Foo', 'Rebrickable 3001']);
    expect(array_keys(PartEvent::where('part_id', $part->id)->sole()->header_changes['new']))->toBe(['description']);
});

it('splits keywords on line breaks and commas', function () {
    Queue::fake();
    Auth::login(User::factory()->create());
    $part = Part::factory()->unofficial()->create(['type' => PartType::Part, 'category' => PartCategory::Brick, 'description' => 'Brick  1 x  2']);

    app(HeaderEdit::class)->storeHeaderData($part, headerEditData($part, ['keywords' => "foo\nbar  baz, qux\r\n\n"]));

    expect($part->fresh()->keywords->pluck('keyword')->sort()->values()->all())->toBe(['Bar baz', 'Foo', 'Qux']);
});

it('queues the image, rebrickable and zip jobs for a saved preview and keyword edit', function () {
    Queue::fake([GeneratePartImage::class, UpdateRebrickable::class, UpdateZip::class]);
    Auth::login(User::factory()->create());
    $part = Part::factory()->unofficial()->create(['type' => PartType::Part, 'category' => PartCategory::Brick, 'description' => 'Brick  1 x  2', 'preview' => PreviewRotation::Default]);

    app(HeaderEdit::class)->storeHeaderData($part, headerEditData($part, ['keywords' => 'New', 'preview_rotation' => PreviewRotation::X180]));

    Queue::assertPushed(GeneratePartImage::class);
    Queue::assertPushed(UpdateRebrickable::class);
    Queue::assertPushed(UpdateZip::class);
});

it('rolls back the whole edit and queues no jobs when saving fails', function () {
    Queue::fake([GeneratePartImage::class, UpdateRebrickable::class, UpdateZip::class]);
    Auth::login(User::factory()->create());
    $legacyUser = User::factory()->create(['name' => 'legacyname', 'realname' => 'Legacy Realname', 'is_legacy' => true]);
    $part = Part::factory()->unofficial()->create(['type' => PartType::Part, 'category' => PartCategory::Brick, 'description' => 'Brick  1 x  2']);
    $part->setKeywords(['Old']);

    expect(fn () => app(HeaderEdit::class)->storeHeaderData($part, headerEditData($part, [
        'keywords' => 'New',
        'history' => [['created_at' => '2024-01-01', 'user_id' => $legacyUser->id, 'comment' => 'Edited']],
    ])))->toThrow(ModelNotFoundException::class);

    expect($part->fresh()->keywords->pluck('keyword')->all())->toBe(['Old']);
    expect(PartEvent::where('part_id', $part->id)->exists())->toBeFalse();
    Queue::assertNotPushed(GeneratePartImage::class);
    Queue::assertNotPushed(UpdateRebrickable::class);
    Queue::assertNotPushed(UpdateZip::class);
});

/**
 * An unofficial part tied only to a Rebrickable part with moulded in colours, or to a print when $number says so.
 */
function colourCombinationPart(string $number = '35660pat0001'): Part
{
    $rbPart = RebrickablePart::create(['number' => $number, 'name' => 'Cap', 'ldraw' => ['35660p01']]);
    $part = Part::factory()->unofficial()->withRebrickablePart($rbPart)->create([
        'filename' => 'parts/35660p01.dat',
        'type' => PartType::Part,
        'category' => PartCategory::Minifig,
        'description' => 'Minifig Hair with Red Cap',
    ]);
    $part->setKeywords(['Colour Combination', 'Foo']);

    return $part->load('keywords', 'rebrickable_parts');
}

it('hides the Colour Combination keyword and keeps it when Rebrickable ties the part only to moulded in colours', function (string $typed) {
    Queue::fake();
    Auth::login(User::factory()->create());
    $part = colourCombinationPart();

    $data = headerEditData($part, []);
    app(HeaderEdit::class)->storeHeaderData($part, [...$data, 'keywords' => $typed]);

    expect($data['keywords'])->toBe('Foo')
        ->and($part->fresh()->keywords->pluck('keyword')->sort()->values()->all())->toBe(['Bar', 'Colour Combination']);
})->with([
    'not typed' => 'Bar',
    'typed anyway' => 'Bar, colour combination',
]);

it('leaves the Colour Combination keyword to the editor without such a tie', function () {
    Queue::fake();
    Auth::login(User::factory()->create());
    $part = colourCombinationPart('35660pr0001');

    $data = headerEditData($part, []);
    app(HeaderEdit::class)->storeHeaderData($part, [...$data, 'keywords' => 'Set 1001']);

    expect($data['keywords'])->toBe('Colour Combination, Foo')
        ->and($part->fresh()->keywords->pluck('keyword')->all())->toBe(['Set 1001']);
});

it('accepts the edit form without Pattern or a Set keyword only while the hidden keyword applies', function (string $number, bool $valid) {
    Queue::fake();
    $editor = User::factory()->create(['ca_confirm' => true]);
    $editor->givePermissionTo(Permission::PartEditHeader->value);
    $this->actingAs($editor);
    $part = colourCombinationPart($number);

    $form = Livewire::test(Show::class, ['part' => $part])
        ->callAction('editHeader', ['description' => 'Minifig Hair with Blue Cap', 'keywords' => 'Foo']);

    $valid ? $form->assertHasNoFormErrors() : $form->assertHasFormErrors(['description', 'keywords']);
    expect($part->fresh()->description)->toBe($valid ? 'Minifig Hair with Blue Cap' : 'Minifig Hair with Red Cap');
})->with([
    'moulded in colours' => ['35660pat0001', true],
    'a print' => ['35660pr0001', false],
]);

it('hides set and CMF keywords and discards typed ones only when Rebrickable lists sets for the part', function (array $firstSets, string $shown, array $expected) {
    Queue::fake();
    Auth::login(User::factory()->create());
    $rbPart = RebrickablePart::create(['number' => '3001pr0001', 'name' => 'Print', 'ldraw' => ['3001p01'], 'first_sets' => $firstSets]);
    $part = Part::factory()->unofficial()->withRebrickablePart($rbPart)->create([
        'filename' => 'parts/3001p01.dat',
        'type' => PartType::Part,
        'category' => PartCategory::Brick,
        'description' => 'Brick with Logo Pattern',
        'is_pattern' => true,
    ]);
    $part->setKeywords(['set 6000', 'CMF', 'Foo']);
    $part->load('keywords');

    $data = headerEditData($part, []);
    app(HeaderEdit::class)->storeHeaderData($part, [...$data, 'keywords' => 'Foo, Set 8888, CMF Series 4']);

    expect($data['keywords'])->toBe($shown)
        ->and($part->fresh()->keywords->pluck('keyword')->sort()->values()->all())->toBe($expected);
})->with([
    'sets listed' => [[['number' => '6000', 'year' => 1990, 'pieces' => 5]], 'Foo', ['Foo', 'Set 6000']],
    'no sets listed' => [[], 'CMF, Foo, Set 6000', ['CMF Series 4', 'Foo', 'Set 8888']],
]);
