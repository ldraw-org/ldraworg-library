<?php

use App\Enums\License;
use App\Enums\Permission;
use App\Jobs\GenerateOmrModelImage;
use App\Livewire\Omr\OmrModel\Add;
use App\Models\Omr\OmrModel;
use App\Models\Omr\Set;
use App\Models\Omr\Theme;
use App\Models\Part\Part;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Forms\Components\TextInput;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    Role::findOrCreate('OMR Author');
    Theme::create(['id' => 1, 'name' => 'Town']);
    $this->set = Set::create(['number' => '6399-1', 'name' => 'Airport Shuttle', 'year' => 1990, 'rb_url' => '', 'theme_id' => 1]);
    $this->author = User::factory()->create(['name' => 'ModelMaker', 'realname' => 'Model Maker']);
    Part::factory()->official()->create(['filename' => 'parts/3001.dat']);

    $approver = User::factory()->create();
    $approver->givePermissionTo(Permission::OmrModelApprove->value);
    $this->actingAs($approver);
});

/**
 * @param list<string> $setRows rows of the Rebrickable sets CSV
 */
function fakeOmrSetCsv(array $setRows = []): void
{
    fakeRebrickableCsv([
        'sets' => ['set_num,name,year,theme_id,num_parts,img_url', ...$setRows],
        'themes' => ['id,name,parent_id', '1,Town,'],
        'inventories' => ['id,version,set_num'],
        'inventory_minifigs' => ['inventory_id,fig_num,quantity'],
        'inventory_sets' => ['inventory_id,set_num,quantity'],
        'inventory_parts' => ['inventory_id,part_num,color_id,quantity,is_spare,img_url'],
    ]);
}

it('fills the set, author and missing parts from the uploaded model', function () {
    Livewire::test(Add::class)
        ->fillForm(['modelfile' => omrModelFile()])
        ->assertSchemaStateSet([
            'set_id' => $this->set->id,
            'author_name' => 'Model Maker',
            'author_username' => 'ModelMaker',
            'alt_model' => false,
            'missing_parts' => true,
        ])
        ->assertSet('checks.errors', [])
        ->assertSet('checks.warnings', ['Parts not in the official library: 99999.dat']);
});

it('marks the upload as an alternate model when the set already has a main model', function () {
    OmrModel::create(['user_id' => $this->author->id, 'set_id' => $this->set->id, 'approved' => true, 'missing_parts' => false, 'missing_patterns' => false, 'missing_stickers' => false, 'alt_model' => false, 'notes' => ['notes' => ''], 'license' => $this->author->license]);

    Livewire::test(Add::class)
        ->fillForm(['modelfile' => omrModelFile()])
        ->assertSchemaStateSet(['alt_model' => true]);
});

it('adds a set from Rebrickable that is not in the OMR yet', function () {
    fakeOmrSetCsv(['10000-1,CSV Set,1990,1,0,']);

    Livewire::test(Add::class)
        ->fillForm(['modelfile' => omrModelFile('10000-1 - CSV Set.mpd')])
        ->assertSchemaStateSet(['set_id' => Set::firstWhere('number', '10000-1')?->id])
        ->assertSet('checks.warnings', ['Parts not in the official library: 99999.dat']);

    expect(Set::where('number', '10000-1')->value('name'))->toBe('CSV Set');
});

it('warns when the set is not at Rebrickable or the author cannot be found', function () {
    fakeOmrSetCsv();
    Http::fake(['rebrickable.com/api/v3/lego/sets/10000-1/*' => Http::response(['detail' => 'Not found.'], 404)]);

    Livewire::test(Add::class)
        ->fillForm(['modelfile' => omrModelFile('10000-1.mpd', 'Nobody [nobody]')])
        ->assertSchemaStateSet(['set_id' => null, 'author_name' => 'Nobody', 'author_username' => 'nobody'])
        ->assertSet('checks.warnings', [
            'Set 10000-1 was not found at Rebrickable, add it from the set field',
            'The author in the file header does not match a library user',
            'Parts not in the official library: 99999.dat',
        ]);
});

it('rejects a file that is not an LDraw model', function () {
    Livewire::test(Add::class)
        ->fillForm(['modelfile' => UploadedFile::fake()->image('6399-1.mpd')])
        ->assertSet('checks.errors', ['The file is not an LDraw text file'])
        ->call('create')
        ->assertHasFormErrors(['modelfile' => 'The model file has errors']);

    expect(OmrModel::count())->toBe(0);
});

it('adds the uploaded model to the set', function () {
    Queue::fake([GenerateOmrModelImage::class]);
    Storage::fake(config('media-library.disk_name'));

    Livewire::test(Add::class)
        ->fillForm(['modelfile' => omrModelFile(), 'notes' => 'Built from instructions'])
        ->call('create')
        ->assertHasNoFormErrors();

    $model = OmrModel::sole();
    expect($model->only(['user_id', 'set_id', 'alt_model', 'missing_parts', 'approved', 'notes']))->toBe([
        'user_id' => $this->author->id,
        'set_id' => $this->set->id,
        'alt_model' => false,
        'missing_parts' => true,
        'approved' => true,
        'notes' => ['notes' => 'Built from instructions'],
    ])
        ->and($model->getFirstMedia('file')->file_name)->toBe('6399-1.mpd')
        ->and($this->author->fresh()->hasRole('OMR Author'))->toBeTrue();
    Queue::assertPushed(GenerateOmrModelImage::class);
});

it('fills the keywords and history from the main model', function () {
    Livewire::test(Add::class)
        ->fillForm(['modelfile' => compliantOmrModelFile()])
        ->assertSchemaStateSet([
            'keywords' => 'monorail, airport',
            'history' => [
                ['date' => '2020-01-02', 'author' => '[ModelMaker]', 'comment' => 'Built'],
                ['date' => '2021-03-04', 'author' => '{Old Author}', 'comment' => 'Fixed colours'],
            ],
        ]);
});

it('stores the model files as Model with the edited main model keywords and history', function () {
    Queue::fake([GenerateOmrModelImage::class]);
    Storage::fake(config('media-library.disk_name'));

    Livewire::test(Add::class)
        ->fillForm(['modelfile' => compliantOmrModelFile()])
        ->fillForm([
            'keywords' => "monorail, airport\nshuttle",
            'history' => [
                ['date' => '2020-01-02', 'author' => '[ModelMaker]', 'comment' => 'Built'],
                ['date' => '2026-12-01', 'author' => '{New Author}', 'comment' => 'Added  doors'],
            ],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $media = OmrModel::sole()->getFirstMedia('file');
    expect(Storage::disk($media->disk)->get($media->getPathRelativeToRoot()))->toBe(implode("\r\n", [
        '0 FILE 6399 - Airport Shuttle.ldr',
        '0 Airport Shuttle',
        '0 Name: 6399 - Airport Shuttle.ldr',
        '0 Author: Model Maker [ModelMaker]',
        '0 !LDRAW_ORG Model',
        '0 !LICENSE Licensed under CC BY 4.0 : see CAreadme.txt',
        '',
        '0 !THEME Town',
        '0 !KEYWORDS monorail, airport, shuttle',
        '',
        '0 !HISTORY 2020-01-02 [ModelMaker] Built',
        '0 !HISTORY 2026-12-01 {New Author} Added doors',
        '',
        '1 16 0 0 0 1 0 0 0 1 0 0 0 1 6399 - cabin.ldr',
        '',
        '0 FILE 6399 - cabin.ldr',
        '0 cabin',
        '0 Name: 6399 - cabin.ldr',
        '0 Author: Model Maker [ModelMaker]',
        '0 !LDRAW_ORG Model',
        '0 !LICENSE Licensed under CC BY 4.0 : see CAreadme.txt',
        '',
        '0 !THEME Town',
        '0 !KEYWORDS cabin',
        '',
        '1 4 0 0 0 1 0 0 0 1 0 0 0 1 3001.dat',
        '1 4 0 0 0 1 0 0 0 1 0 0 0 1 6399 - 99999.dat',
        '',
        '0 FILE 6399 - 99999.dat',
        '0 Brick 1 x 1 x 9',
        '0 Name: 6399 - 99999.dat',
        '0 Author: Part Maker [PartMaker]',
        '0 !LDRAW_ORG Unofficial_Part',
        '',
        '0 !HISTORY 2022-05-06 [PartMaker] Made',
        '',
        '1 16 0 0 0 1 0 0 0 1 0 0 0 1 3001.dat',
    ]) . "\r\n");
});

it('makes the uploaded file OMR compliant under the author and their license', function () {
    Queue::fake([GenerateOmrModelImage::class]);
    Storage::fake(config('media-library.disk_name'));

    Livewire::test(Add::class)
        ->fillForm(['modelfile' => omrModelFile()])
        ->call('create')
        ->assertHasNoFormErrors();

    $media = OmrModel::sole()->getFirstMedia('file');
    expect(Storage::disk($media->disk)->get($media->getPathRelativeToRoot()))->toBe(implode("\r\n", [
        '0 FILE 6399 - Airport Shuttle.ldr',
        '0 Airport Shuttle',
        '0 Name: 6399 - Airport Shuttle.ldr',
        '0 Author: Model Maker [ModelMaker]',
        '0 !LDRAW_ORG Model',
        '0 !LICENSE Licensed under CC BY 4.0 : see CAreadme.txt',
        '',
        '0 !THEME Town',
        '',
        '1 16 0 0 0 1 0 0 0 1 0 0 0 1 6399 - cabin.ldr',
        '',
        '0 FILE 6399 - cabin.ldr',
        '0 cabin',
        '0 Name: 6399 - cabin.ldr',
        '0 Author: Model Maker [ModelMaker]',
        '0 !LDRAW_ORG Model',
        '0 !LICENSE Licensed under CC BY 4.0 : see CAreadme.txt',
        '',
        '0 !THEME Town',
        '',
        '1 4 0 0 0 1 0 0 0 1 0 0 0 1 3001.dat',
        '1 4 0 0 0 1 0 0 0 1 0 0 0 1 99999.dat',
    ]) . "\r\n");
});

it('uses the license of an author who is a library user, not the file license', function () {
    Queue::fake([GenerateOmrModelImage::class]);
    Storage::fake(config('media-library.disk_name'));
    $this->author->update(['license' => License::CC0]);

    Livewire::test(Add::class)
        ->fillForm(['modelfile' => compliantOmrModelFile()])
        ->assertFormFieldHidden('license')
        ->call('create')
        ->assertHasNoFormErrors();

    $model = OmrModel::sole();
    $media = $model->getFirstMedia('file');
    expect($model->license)->toBe(License::CC0)
        ->and(Storage::disk($media->disk)->get($media->getPathRelativeToRoot()))
        ->toContain(License::CC0->ldrawString())
        ->not->toContain('CC BY 4.0');
});

it('adds an author who is not a library user under the file license with a placeholder email', function () {
    Queue::fake([GenerateOmrModelImage::class]);
    Storage::fake(config('media-library.disk_name'));

    Livewire::test(Add::class)
        ->fillForm(['modelfile' => compliantOmrModelFile('New Person [newbie]')])
        ->assertSchemaStateSet(['author_name' => 'New Person', 'author_username' => 'newbie'])
        ->assertFormFieldVisible('author_email')
        ->assertFormFieldHidden('license')
        ->call('create')
        ->assertHasNoFormErrors();

    $author = User::firstWhere('name', 'newbie');
    expect($author->only(['realname', 'email', 'license', 'is_synthetic', 'is_legacy']))->toBe([
        'realname' => 'New Person',
        'email' => 'newbie@ldraw.org',
        'license' => License::CC_BY_4,
        'is_synthetic' => false,
        'is_legacy' => false,
    ])
        ->and($author->hasRole('OMR Author'))->toBeTrue()
        ->and(OmrModel::sole()->only(['user_id', 'license']))->toBe(['user_id' => $author->id, 'license' => License::CC_BY_4]);
});

it('asks for the license of a new author when the file has none an OMR model may have', function () {
    Queue::fake([GenerateOmrModelImage::class]);
    Storage::fake(config('media-library.disk_name'));

    $page = Livewire::test(Add::class)
        ->fillForm(['modelfile' => omrModelFile(author: 'New Person [newbie]')])
        ->assertFormFieldVisible('license')
        ->call('create')
        ->assertHasFormErrors(['license' => 'required']);
    expect(User::where('name', 'newbie')->exists())->toBeFalse();

    $page->fillForm(['license' => License::CC0->value, 'author_email' => 'new@example.com'])
        ->call('create')
        ->assertHasNoFormErrors();

    $author = User::firstWhere('name', 'newbie');
    $media = OmrModel::sole()->getFirstMedia('file');
    expect($author->only(['email', 'license']))->toBe(['email' => 'new@example.com', 'license' => License::CC0])
        ->and(OmrModel::sole()->license)->toBe(License::CC0)
        ->and(Storage::disk($media->disk)->get($media->getPathRelativeToRoot()))->toContain(
            '0 Author: New Person [newbie]',
            License::CC0->ldrawString(),
        );
});

it('locks the author fields for a library user until the author is changed', function () {
    $other = User::factory()->create(['name' => 'OtherMaker', 'realname' => 'Other Maker']);

    Livewire::test(Add::class)
        ->fillForm(['modelfile' => compliantOmrModelFile()])
        ->assertFormFieldReadOnly('author_name')
        ->assertFormFieldReadOnly('author_username')
        ->callAction(TestAction::make('changeAuthor')->schemaComponent('authorActions'))
        ->assertSchemaStateSet(['author_name' => null, 'author_username' => null])
        ->assertFormFieldExists('author_name', fn (TextInput $field): bool => ! $field->isReadOnly())
        ->assertFormFieldExists('author_username', fn (TextInput $field): bool => ! $field->isReadOnly())
        ->fillForm(['author_username' => 'OtherMaker'])
        ->assertSchemaStateSet(['author_name' => 'Other Maker'])
        ->assertFormFieldReadOnly('author_username');
});

it('leaves the author fields editable for an author who is not a library user', function () {
    Livewire::test(Add::class)
        ->fillForm(['modelfile' => compliantOmrModelFile('New Person [newbie]')])
        ->assertFormFieldExists('author_name', fn (TextInput $field): bool => ! $field->isReadOnly())
        ->assertFormFieldExists('author_username', fn (TextInput $field): bool => ! $field->isReadOnly())
        ->assertSchemaComponentHidden('authorActions', 'form');
});

it('rejects a new author with the real name of a library user', function () {
    Livewire::test(Add::class)
        ->fillForm(['modelfile' => compliantOmrModelFile()])
        ->fillForm(['author_name' => 'Model Maker', 'author_username' => 'someoneelse'])
        ->call('create')
        ->assertHasFormErrors(['author_name' => 'A library user already has this real name, use their username']);

    expect(User::where('name', 'someoneelse')->exists())->toBeFalse()
        ->and(OmrModel::count())->toBe(0);
});

it('rejects a history author that is not a username or real name', function () {
    Livewire::test(Add::class)
        ->fillForm(['modelfile' => omrModelFile()])
        ->fillForm(['history' => [['date' => '2026-12-01', 'author' => 'Model Maker', 'comment' => 'Built']]])
        ->call('create')
        ->assertHasFormErrors(['history.0.author' => 'regex']);

    expect(OmrModel::count())->toBe(0);
});

it('searches sets by number or name and labels them with both', function () {
    Set::create(['number' => '6400-1', 'name' => 'Rescue Helicopter', 'year' => 1990, 'rb_url' => '', 'theme_id' => 1]);
    $setField = Livewire::test(Add::class)->instance()->form->getComponent('set_id');

    expect($setField->getSearchResults('6399'))->toBe([$this->set->id => '6399-1 - Airport Shuttle'])
        ->and($setField->getSearchResults('Helicopter'))->toBe([Set::firstWhere('number', '6400-1')->id => '6400-1 - Rescue Helicopter']);
});

it('adds a missing set from the set field', function () {
    fakeOmrSetCsv(['10000-1,CSV Set,1990,1,0,']);

    Livewire::test(Add::class)
        ->assertSeeHtml('wire:partial="action-modals"')
        ->callAction(TestAction::make('createOption')->schemaComponent('set_id'), data: ['number' => '10000'])
        ->assertHasNoErrors()
        ->assertSchemaStateSet(['set_id' => Set::firstWhere('number', '10000-1')?->id]);

    expect(Set::where('number', '10000-1')->exists())->toBeTrue();
});

it('refuses users who cannot approve OMR models', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('omr.add'))
        ->assertForbidden();
});
