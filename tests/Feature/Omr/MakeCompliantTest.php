<?php

use App\Enums\License;
use App\Enums\PartCategory;
use App\Enums\PartType;
use App\Livewire\Omr\OmrModel\MakeCompliant;
use App\Models\Omr\Set;
use App\Models\Omr\Theme;
use App\Models\Part\Part;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Filament\Actions\Testing\TestAction;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    Theme::create(['id' => 1, 'name' => 'Western']);
    Theme::create(['id' => 2, 'name' => 'Space']);
    $this->set = Set::create(['number' => '6712-1', 'name' => 'Sheriff\'s Showdown', 'year' => 1997, 'rb_url' => '', 'theme_id' => 1]);
    Set::create(['number' => '6901-2', 'name' => 'Space Plane', 'year' => 1998, 'rb_url' => '', 'theme_id' => 2]);
    User::factory()->create(['name' => 'jsmith', 'realname' => 'Joe Smith']);
    Part::factory()->official()->create(['filename' => 'parts/3001.dat']);
});

/**
 * An upload whose main model is by a library user under CC BY 4.0, so the form only needs the set
 * when the file name does not give it.
 *
 * @param list<string> $lines
 */
function compliantUpload(string $filename, array $lines, string $author = 'Joe Smith [jsmith]', License $license = License::CC_BY_4): UploadedFile
{
    if (! preg_grep('~^0 FILE ~', $lines)) {
        $lines = ["0 Author: {$author}", $license->ldrawString(), ...$lines];
    }

    return UploadedFile::fake()->createWithContent($filename, implode("\r\n", $lines) . "\r\n");
}

/**
 * @return list<string>
 */
function downloadedLines(Testable $component): array
{
    return explode("\r\n", rtrim(base64_decode(data_get($component->effects, 'download.content')), "\r\n"));
}

it('is open to guests and linked from the OMR menu', function () {
    $this->get(route('omr.make-compliant'))
        ->assertOk()
        ->assertSee(route('omr.make-compliant'), false);
});

it('asks for nothing the file gives', function () {
    Livewire::test(MakeCompliant::class)
        ->fillForm(['modelfile' => compliantUpload('6712 - Main.ldr', ['1 4 0 0 0 1 0 0 0 1 0 0 0 1 3001.dat'])])
        ->assertFormFieldHidden('set_id')
        ->assertFormFieldHidden('author_name')
        ->assertFormFieldHidden('author_username')
        ->assertFormFieldHidden('license')
        ->assertSee('Set: 6712-1 - Sheriff&#039;s Showdown', false)
        ->assertSee('Author: Joe Smith [jsmith]')
        ->call('make')
        ->assertHasNoFormErrors()
        ->assertFileDownloaded('6712 - Sheriff\'s Showdown.mpd');
});

it('asks for the set when the file name does not give one', function () {
    $component = Livewire::test(MakeCompliant::class)
        ->fillForm(['modelfile' => compliantUpload('model.ldr', ['1 4 0 0 0 1 0 0 0 1 0 0 0 1 3001.dat'])])
        ->assertFormFieldVisible('set_id')
        ->call('make')
        ->assertHasFormErrors(['set_id' => 'required'])
        ->fillForm(['set_id' => $this->set->id])
        ->call('make')
        ->assertHasNoFormErrors()
        ->assertFileDownloaded('6712 - Sheriff\'s Showdown.mpd');

    expect(downloadedLines($component)[0])->toBe('0 FILE 6712 - model.ldr');
});

it('resets the page when the file is removed, so another can be made', function () {
    Livewire::test(MakeCompliant::class)
        ->fillForm(['modelfile' => compliantUpload('model.ldr', ['1 4 0 0 0 1 0 0 0 1 0 0 0 1 3001.dat'], 'Willy Tschager [Holly-Wood]')])
        ->call('make')
        ->assertHasFormErrors(['set_id' => 'required'])
        ->fillForm(['set_id' => $this->set->id, 'sub_model_name' => 'Alternate', 'embed_unofficial' => false])
        ->call('make')
        ->assertFileDownloaded('6712 - Sheriff\'s Showdown - Alternate.mpd')
        ->fillForm(['modelfile' => []])
        ->assertSet('madeFilename', null)
        ->assertSet('renamed', [])
        ->assertFormFieldHidden('set_id')
        ->assertFormFieldHidden('author_name')
        ->assertDontSee('From the file')
        ->assertSchemaStateSet(['set_id' => null, 'sub_model_name' => null, 'author_name' => null, 'embed_unofficial' => true])
        ->fillForm(['modelfile' => [compliantUpload('6901-2.ldr', ['1 4 0 0 0 1 0 0 0 1 0 0 0 1 3001.dat'])]])
        ->assertHasNoFormErrors()
        ->assertFormFieldHidden('set_id')
        ->call('make')
        ->assertFileDownloaded('6901-2 - Space Plane.mpd');
});

it('asks for the author when they are not a library user, filled in from the file', function () {
    $component = Livewire::test(MakeCompliant::class)
        ->fillForm(['modelfile' => compliantUpload('6712.ldr', ['1 4 0 0 0 1 0 0 0 1 0 0 0 1 3001.dat'], 'Willy Tschager [Holly-Wood]')])
        ->assertFormFieldVisible('author_name')
        ->assertSchemaStateSet(['author_name' => 'Willy Tschager', 'author_username' => 'Holly-Wood'])
        ->fillForm(['author_username' => ''])
        ->call('make')
        ->assertHasFormErrors(['author_username' => 'required'])
        ->fillForm(['author_username' => 'HollyWood'])
        ->call('make')
        ->assertHasNoFormErrors();

    expect(downloadedLines($component)[3])->toBe('0 Author: Willy Tschager [HollyWood]');
});

it('uses the library user whose username is typed as the author', function () {
    $component = Livewire::test(MakeCompliant::class)
        ->fillForm(['modelfile' => compliantUpload('6712.ldr', ['1 4 0 0 0 1 0 0 0 1 0 0 0 1 3001.dat'], 'LDraw')])
        ->fillForm(['author_name' => 'Joseph Smith', 'author_username' => 'jsmith'])
        ->call('make')
        ->assertHasNoFormErrors();

    expect(downloadedLines($component)[3])->toBe('0 Author: Joe Smith [jsmith]');
});

it('fills the author from the signed in user when the file has none', function () {
    $this->actingAs(User::factory()->create(['name' => 'msmith', 'realname' => 'Mary Smith']));

    Livewire::test(MakeCompliant::class)
        ->fillForm(['modelfile' => UploadedFile::fake()->createWithContent('6712.ldr', '1 4 0 0 0 1 0 0 0 1 0 0 0 1 3001.dat')])
        ->assertSchemaStateSet(['author_name' => 'Mary Smith', 'author_username' => 'msmith']);
});

it('asks for the license, limited to CC BY 4.0 and CC0, when the file has another', function (array $licenseLines) {
    $component = Livewire::test(MakeCompliant::class)
        ->fillForm(['modelfile' => compliantUpload('6712.mpd', [
            '0 FILE main.ldr',
            '0 Author: Joe Smith [jsmith]',
            $licenseLines[0],
            '1 4 0 0 0 1 0 0 0 1 0 0 0 1 horse.ldr',
            '0 FILE horse.ldr',
            $licenseLines[1],
            '1 4 0 0 0 1 0 0 0 1 0 0 0 1 3001.dat',
        ])])
        ->assertFormFieldVisible('license')
        ->assertFormFieldExists('license', fn ($field): bool => array_keys($field->getOptions()) === [License::CC_BY_4->value, License::CC0->value])
        ->call('make')
        ->assertHasFormErrors(['license' => 'required'])
        ->fillForm(['license' => License::CC0->value])
        ->call('make')
        ->assertHasNoFormErrors();

    expect(downloadedLines($component))->toContain(License::CC0->ldrawString())
        ->not->toContain(License::CC_BY_4->ldrawString());
})->with([
    'an old license' => [['0 !LICENSE Redistributable under CCAL version 2.0 : see CAreadme.txt', '0 !LICENSE Redistributable under CCAL version 2.0 : see CAreadme.txt']],
    'CC BY 2.0' => [[License::CC_BY_2->ldrawString(), License::CC_BY_2->ldrawString()]],
    'none' => [['0 // no license', '0 // no license']],
    'mixed' => [[License::CC_BY_4->ldrawString(), License::CC0->ldrawString()]],
]);

it('renames the files and gives each model file the standard header and author, leaving the headers of parts the MPD has as they are', function () {
    $component = Livewire::test(MakeCompliant::class)
        ->fillForm(['modelfile' => compliantUpload('6712.mpd', [
            '0 FILE main.ldr',
            '0 Untitled',
            '0 Name: main.ldr',
            '0 Author: Joe Smith [jsmith]',
            '0 Unofficial Model',
            License::CC_BY_4->ldrawString(),
            '0 !KEYWORDS western, sheriff',
            '0 !HISTORY 2011-08-01 [jsmith] Initial creation',
            '',
            '1 0 0 0 0 1 0 0 0 1 0 0 0 1 Horse.ldr',
            '1 0 0 0 0 1 0 0 0 1 0 0 0 1 horse.LDR',
            '1 0 0 0 0 1 0 0 0 1 0 0 0 1 33956.dat',
            '0 STEP',
            '0 FILE Horse.ldr',
            '0 Horse',
            '0 Author: Willy Tschager [Holly-Wood]',
            '0 !LDRAW_ORG Model',
            License::CC_BY_4->ldrawString(),
            '0 // the saddle comes next',
            '1 4 0 0 0 1 0 0 0 1 0 0 0 1 3001.dat',
            '0 FILE 33956.dat',
            '0 Saddle',
            '0 Name: 33956.dat',
            '0 Author: Willy Tschager [Holly-Wood]',
            '0 !LDRAW_ORG Unofficial_Part',
            '1 16 0 0 0 1 0 0 0 1 0 0 0 1 s\\33956s01.dat',
            '0 FILE s\\33956s01.dat',
            '0 ~Saddle Subpart',
            '0 Name: s\\33956s01.dat',
            '0 !LDRAW_ORG Unofficial_Subpart',
            '3 16 0 0 0 1 0 0 0 1 0',
        ])])
        ->fillForm(['sub_model_name' => 'Showdown'])
        ->call('make')
        ->assertHasNoFormErrors()
        ->assertFileDownloaded('6712 - Sheriff\'s Showdown - Showdown.mpd')
        ->assertSet('renamed', [
            'main.ldr' => '6712 - main.ldr',
            'Horse.ldr' => '6712 - Horse.ldr',
            '33956.dat' => '6712 - 33956.dat',
            's\\33956s01.dat' => '6712 - s\\33956s01.dat',
        ])
        ->assertSet('embedded', [])
        ->assertSet('warnings', ['Embedded parts not in the LDraw library or on the Parts Tracker, check they still work with the current library: 33956.dat, s\\33956s01.dat']);

    expect(downloadedLines($component))->toBe([
        '0 FILE 6712 - main.ldr',
        '0 main',
        '0 Name: 6712 - main.ldr',
        '0 Author: Joe Smith [jsmith]',
        '0 !LDRAW_ORG Unofficial_Model',
        '0 !LICENSE Licensed under CC BY 4.0 : see CAreadme.txt',
        '',
        '0 !THEME Western',
        '0 !KEYWORDS western, sheriff',
        '',
        '0 !HISTORY 2011-08-01 [jsmith] Initial creation',
        '',
        '1 0 0 0 0 1 0 0 0 1 0 0 0 1 6712 - Horse.ldr',
        '1 0 0 0 0 1 0 0 0 1 0 0 0 1 6712 - Horse.ldr',
        '1 0 0 0 0 1 0 0 0 1 0 0 0 1 6712 - 33956.dat',
        '0 STEP',
        '',
        '0 FILE 6712 - Horse.ldr',
        '0 Horse',
        '0 Name: 6712 - Horse.ldr',
        '0 Author: Joe Smith [jsmith]',
        '0 !LDRAW_ORG Unofficial_Model',
        '0 !LICENSE Licensed under CC BY 4.0 : see CAreadme.txt',
        '',
        '0 !THEME Western',
        '',
        '0 // the saddle comes next',
        '1 4 0 0 0 1 0 0 0 1 0 0 0 1 3001.dat',
        '',
        '0 FILE 6712 - 33956.dat',
        '0 Saddle',
        '0 Name: 33956.dat',
        '0 Author: Willy Tschager [Holly-Wood]',
        '0 !LDRAW_ORG Unofficial_Part',
        '1 16 0 0 0 1 0 0 0 1 0 0 0 1 6712 - s\\33956s01.dat',
        '',
        '0 FILE 6712 - s\\33956s01.dat',
        '0 ~Saddle Subpart',
        '0 Name: s\\33956s01.dat',
        '0 !LDRAW_ORG Unofficial_Subpart',
        '3 16 0 0 0 1 0 0 0 1 0',
    ]);
});

it('wraps a single model file and keeps the set number qualifier', function () {
    $component = Livewire::test(MakeCompliant::class)
        ->fillForm(['modelfile' => [compliantUpload('6901-2.ldr', ['1 4 0 0 0 1 0 0 0 1 0 0 0 1 3001.dat'])]])
        ->call('make')
        ->assertFileDownloaded('6901-2 - Space Plane.mpd');

    expect(downloadedLines($component))->toBe([
        '0 FILE 6901-2 - Main.ldr',
        '0 Main',
        '0 Name: 6901-2 - Main.ldr',
        '0 Author: Joe Smith [jsmith]',
        '0 !LDRAW_ORG Unofficial_Model',
        '0 !LICENSE Licensed under CC BY 4.0 : see CAreadme.txt',
        '',
        '0 !THEME Space',
        '',
        '1 4 0 0 0 1 0 0 0 1 0 0 0 1 3001.dat',
    ]);
});

it('includes unofficial parts and their unofficial subfiles under set-prefixed names', function () {
    $subfile = Part::factory()->unofficial()->withBody('3 16 0 0 0 1 0 0 0 1 0')->create([
        'filename' => 'parts/s/33956s01.dat',
        'header' => "0 ~Subpart\n0 Name: s\\33956s01.dat",
    ]);
    $part = Part::factory()->unofficial()->withBody('1 16 0 0 0 1 0 0 0 1 0 0 0 1 s\\33956s01.dat')->create([
        'filename' => 'parts/33956.dat',
        'header' => implode("\n", [
            '0 Part',
            '0 Name: 33956.dat',
            '0 Author: Willy Tschager [Holly-Wood]',
            '0 !LDRAW_ORG Unofficial_Part',
            License::CC_BY_4->ldrawString(),
            '',
            '0 BFC CERTIFY CCW',
            '',
            '0 !HISTORY 2020-01-01 [Holly-Wood] Original',
        ]),
    ]);
    $part->subparts()->attach($subfile->id);

    $component = Livewire::test(MakeCompliant::class)
        ->fillForm(['modelfile' => compliantUpload('6712.ldr', [
            '1 4 0 0 0 1 0 0 0 1 0 0 0 1 33956.dat',
            '1 4 0 0 0 1 0 0 0 1 0 0 0 1 3001.dat',
        ])])
        ->call('make')
        ->assertSet('embedded', ['33956.dat', 's\\33956s01.dat'])
        ->assertSet('warnings', []);

    expect(array_slice(downloadedLines($component), 9))->toBe([
        '1 4 0 0 0 1 0 0 0 1 0 0 0 1 6712 - 33956.dat',
        '1 4 0 0 0 1 0 0 0 1 0 0 0 1 3001.dat',
        '',
        '0 FILE 6712 - 33956.dat',
        '0 Part',
        '0 Name: 33956.dat',
        '0 Author: Willy Tschager [Holly-Wood]',
        '0 !LDRAW_ORG Unofficial_Part',
        '0 !LICENSE Licensed under CC BY 4.0 : see CAreadme.txt',
        '',
        '0 BFC CERTIFY CCW',
        '',
        '0 !HISTORY 2020-01-01 [Holly-Wood] Original',
        '',
        '1 16 0 0 0 1 0 0 0 1 0 0 0 1 6712 - s\\33956s01.dat',
        '',
        '0 FILE 6712 - s\\33956s01.dat',
        '0 ~Subpart',
        '0 Name: s\\33956s01.dat',
        '',
        '3 16 0 0 0 1 0 0 0 1 0',
    ]);
});

it('warns about unofficial parts it was told not to include and parts that do not exist', function () {
    Part::factory()->unofficial()->create(['filename' => 'parts/33956.dat']);

    Livewire::test(MakeCompliant::class)
        ->fillForm(['modelfile' => compliantUpload('6712.ldr', [
            '1 4 0 0 0 1 0 0 0 1 0 0 0 1 33956.dat',
            '1 4 0 0 0 1 0 0 0 1 0 0 0 1 nosuchpart.dat',
        ])])
        ->fillForm(['embed_unofficial' => false])
        ->call('make')
        ->assertSet('embedded', [])
        ->assertSet('warnings', [
            'Not found in the LDraw library or the Parts Tracker, use a substitute: nosuchpart.dat',
            'Unofficial parts must be included in the MPD: 33956.dat',
        ]);
});

it('warns about mirrored parts but not mirrored submodels', function () {
    Livewire::test(MakeCompliant::class)
        ->fillForm(['modelfile' => compliantUpload('6712.mpd', [
            '0 FILE main.ldr',
            '0 Author: Joe Smith [jsmith]',
            License::CC_BY_4->ldrawString(),
            '1 4 0 0 0 -1 0 0 0 1 0 0 0 1 3001.dat',
            '1 4 0 0 0 -1 0 0 0 1 0 0 0 1 half.ldr',
            '0 FILE half.ldr',
            License::CC_BY_4->ldrawString(),
            '1 4 0 0 0 1 0 0 0 1 0 0 0 1 3001.dat',
        ])])
        ->call('make')
        ->assertSet('warnings', ['6712 - main.ldr has 1 mirrored part, mirroring is strongly discouraged']);
});

it('leaves a compliant file unchanged', function () {
    $made = downloadedLines(
        Livewire::test(MakeCompliant::class)
            ->fillForm(['modelfile' => compliantUpload('6712.mpd', [
                '0 FILE main.ldr',
                '0 Author: Joe Smith [jsmith]',
                '0 !KEYWORDS western',
                '1 4 0 0 0 1 0 0 0 1 0 0 0 1 horse.ldr',
                '0 FILE horse.ldr',
                '1 4 0 0 0 1 0 0 0 1 0 0 0 1 3001.dat',
                '1 4 0 0 0 1 0 0 0 1 0 0 0 1 saddle.dat',
                '0 FILE saddle.dat',
                '0 Saddle',
                '0 !LDRAW_ORG Unofficial_Part',
                '3 16 0 0 0 1 0 0 0 1 0',
            ])])
            ->fillForm(['license' => License::CC_BY_4->value])
            ->call('make')
    );

    $remade = Livewire::test(MakeCompliant::class)
        ->fillForm(['modelfile' => compliantUpload('6712 - Sheriff\'s Showdown.mpd', $made)])
        ->assertFormFieldHidden('license')
        ->call('make')
        ->assertSet('renamed', []);

    expect(downloadedLines($remade))->toBe($made);
});

it('refuses files that are not LDraw text files', function () {
    Livewire::test(MakeCompliant::class)
        ->fillForm(['modelfile' => UploadedFile::fake()->createWithContent('texture.png', uncompressedTexmapPng())])
        ->assertHasErrors(['data.modelfile'])
        ->assertFormFieldHidden('set_id');
});

/**
 * Rebrickable downloads with set 10000-1 in a theme the OMR does not have yet.
 */
function compliantSetCsv(): void
{
    fakeRebrickableCsv([
        'sets' => ['set_num,name,year,theme_id,num_parts,img_url', '10000-1,CSV Set,1990,3,0,'],
        'themes' => ['id,name,parent_id', '1,Western,', '2,Space,', '3,Pirates,'],
        'inventories' => ['id,version,set_num'],
        'inventory_minifigs' => ['inventory_id,fig_num,quantity'],
        'inventory_sets' => ['inventory_id,set_num,quantity'],
        'inventory_parts' => ['inventory_id,part_num,color_id,quantity,is_spare,img_url'],
    ]);
}

it('adds the set the file name gives from the Rebrickable downloads', function () {
    Http::preventStrayRequests();
    compliantSetCsv();

    Livewire::test(MakeCompliant::class)
        ->fillForm(['modelfile' => compliantUpload('10000 - CSV Set.ldr', ['1 4 0 0 0 1 0 0 0 1 0 0 0 1 3001.dat'])])
        ->assertFormFieldHidden('set_id')
        ->call('make')
        ->assertFileDownloaded('10000 - CSV Set.mpd');

    expect(Set::firstWhere('number', '10000-1'))
        ->name->toBe('CSV Set')
        ->theme->name->toBe('Pirates');
});

it('asks for the set without the API when the downloads do not have the one the file name gives', function () {
    Http::preventStrayRequests();
    compliantSetCsv();

    Livewire::test(MakeCompliant::class)
        ->fillForm(['modelfile' => compliantUpload('20000 - Unknown.ldr', ['1 4 0 0 0 1 0 0 0 1 0 0 0 1 3001.dat'])])
        ->assertFormFieldVisible('set_id');

    expect(Set::where('number', '20000-1')->exists())->toBeFalse();
});

it('adds a set from the Rebrickable downloads in the set field, without the API', function () {
    Http::preventStrayRequests();
    compliantSetCsv();

    $upload = compliantUpload('model.ldr', ['1 4 0 0 0 1 0 0 0 1 0 0 0 1 3001.dat']);

    Livewire::test(MakeCompliant::class)
        ->fillForm(['modelfile' => $upload])
        ->callAction(TestAction::make('createOption')->schemaComponent('set_id'), data: ['number' => '20000'])
        ->assertHasActionErrors(['number']);

    Livewire::test(MakeCompliant::class)
        ->fillForm(['modelfile' => $upload])
        ->callAction(TestAction::make('createOption')->schemaComponent('set_id'), data: ['number' => '10000'])
        ->assertHasNoActionErrors()
        ->assertSchemaStateSet(['set_id' => Set::firstWhere('number', '10000-1')?->id]);
});

it('points references to moved parts at the parts they moved to, placed as the moved part places them', function () {
    $movedPart = fn (string $name, string $line) => Part::factory()->official()->withBody($line)->create([
        'filename' => "parts/{$name}",
        'category' => PartCategory::Moved,
    ]);
    $movedPart('100.dat', '1 16 0 0 0 1 0 0 0 1 0 0 0 1 3665.dat');
    $movedPart('109.dat', '1 16 0 30 0 1 0 0 0 1 0 0 0 1 2910.dat');
    $movedPart('2301.dat', '1 16 0 0 0 0 0 -1 0 1 0 1 0 0 2301b.dat');
    $movedPart('old.dat', '1 16 0 0 0 1 0 0 0 1 0 0 0 1 2301.dat');
    $movedPart('red.dat', '1 4 0 0 0 1 0 0 0 1 0 0 0 1 3001.dat');
    Part::factory()->official()->create(['filename' => 'parts/3665.dat']);
    Part::factory()->official()->create(['filename' => 'parts/2910.dat']);
    Part::factory()->official()->create(['filename' => 'parts/2301b.dat']);

    $component = Livewire::test(MakeCompliant::class)
        ->fillForm(['modelfile' => compliantUpload('6712.ldr', [
            '1 2 10 20 30 1 0 0 0 1 0 0 0 1 100.dat',
            '1 2 10 20 30 1 0 0 0 0 -1 0 1 0 109.dat',
            '1 2 10 20 30 1 0 0 0 1 0 0 0 1 OLD.DAT',
            '1 2 10 20 30 1 0 0 0 1 0 0 0 1 red.dat',
        ])])
        ->call('make')
        ->assertSet('moved', ['100.dat' => '3665.dat', '109.dat' => '2910.dat', 'OLD.DAT' => '2301b.dat', 'red.dat' => '3001.dat'])
        ->assertSet('warnings', []);

    expect(array_slice(downloadedLines($component), 9))->toBe([
        '1 2 10 20 30 1 0 0 0 1 0 0 0 1 3665.dat',
        '1 2 10 20 60 1 0 0 0 0 -1 0 1 0 2910.dat',
        '1 2 10 20 30 0 0 -1 0 1 0 1 0 0 2301b.dat',
        '1 4 10 20 30 1 0 0 0 1 0 0 0 1 3001.dat',
    ]);
});

it('gives data files the set prefix and points the texture maps at them', function () {
    $component = Livewire::test(MakeCompliant::class)
        ->fillForm(['modelfile' => compliantUpload('6712.mpd', [
            '0 FILE main.ldr',
            '0 Author: Joe Smith [jsmith]',
            License::CC_BY_4->ldrawString(),
            '0 !TEXMAP START PLANAR -10 0 -10 10 0 -10 -10 0 10 sign.png GLOSSMAP sign gloss.png',
            '0 !TEXMAP NEXT CYLINDRICAL 0 0 0 0 -10 0 10 0 0 360 Sign.PNG',
            '0 !TEXMAP START PLANAR -10 0 -10 10 0 -10 -10 0 10 3001p01.png',
            '1 4 0 0 0 1 0 0 0 1 0 0 0 1 3001.dat',
            '0 !TEXMAP END',
            '0 !DATA sign.png',
            '0 !: iVBORw0KGgo=',
            '0 !DATA sign gloss.png',
            '0 !: iVBORw0KGgo=',
            '0 !DATA 6712 - done.png',
            '0 !: iVBORw0KGgo=',
        ])])
        ->call('make')
        ->assertSet('renamed', [
            'main.ldr' => '6712 - main.ldr',
            'sign.png' => '6712 - sign.png',
            'sign gloss.png' => '6712 - sign gloss.png',
        ]);

    expect(array_slice(downloadedLines($component), 9))->toBe([
        '0 !TEXMAP START PLANAR -10 0 -10 10 0 -10 -10 0 10 6712 - sign.png GLOSSMAP 6712 - sign gloss.png',
        '0 !TEXMAP NEXT CYLINDRICAL 0 0 0 0 -10 0 10 0 0 360 6712 - sign.png',
        '0 !TEXMAP START PLANAR -10 0 -10 10 0 -10 -10 0 10 3001p01.png',
        '1 4 0 0 0 1 0 0 0 1 0 0 0 1 3001.dat',
        '0 !TEXMAP END',
        '',
        '0 !DATA 6712 - sign.png',
        '0 !: iVBORw0KGgo=',
        '',
        '0 !DATA 6712 - sign gloss.png',
        '0 !: iVBORw0KGgo=',
        '',
        '0 !DATA 6712 - done.png',
        '0 !: iVBORw0KGgo=',
    ]);
});

it('gives the textures of the unofficial parts it includes the set prefix', function () {
    $texture = Part::factory()->unofficial()->create([
        'filename' => 'parts/textures/33956p01.png',
        'type' => PartType::PartTexmap,
    ]);
    $texture->body->update(['body' => base64_encode('png')]);
    $part = Part::factory()->unofficial()->withBody('0 !TEXMAP START PLANAR -10 0 -10 10 0 -10 -10 0 10 33956p01.png')->create([
        'filename' => 'parts/33956.dat',
        'header' => '0 Part',
    ]);
    $part->subparts()->attach($texture->id);

    $component = Livewire::test(MakeCompliant::class)
        ->fillForm(['modelfile' => compliantUpload('6712.ldr', ['1 4 0 0 0 1 0 0 0 1 0 0 0 1 33956.dat'])])
        ->call('make')
        ->assertSet('embedded', ['33956.dat', '33956p01.png']);

    expect(downloadedLines($component))
        ->toContain('0 !TEXMAP START PLANAR -10 0 -10 10 0 -10 -10 0 10 6712 - 33956p01.png')
        ->toContain('0 !DATA 6712 - 33956p01.png')
        ->toContain('0 !: ' . base64_encode('png'));
});

it('offers to replace or update embedded parts only when the library has changed them', function () {
    Livewire::test(MakeCompliant::class)
        ->fillForm(['modelfile' => compliantUpload('6712.mpd', [
            '0 FILE main.ldr',
            '0 Author: Joe Smith [jsmith]',
            License::CC_BY_4->ldrawString(),
            '1 4 0 0 0 1 0 0 0 1 0 0 0 1 custom.dat',
            '0 FILE custom.dat',
            '0 !LDRAW_ORG Unofficial_Part',
            '3 16 0 0 0 1 0 0 0 1 0',
        ])])
        ->assertFormFieldHidden('remove_official')
        ->assertFormFieldHidden('update_unofficial');
});

it('replaces embedded parts that are now official when asked', function () {
    Part::factory()->official()->create(['filename' => 'parts/textures/3001p01.png', 'type' => PartType::PartTexmap]);
    $upload = compliantUpload('6712.mpd', [
        '0 FILE main.ldr',
        '0 Author: Joe Smith [jsmith]',
        License::CC_BY_4->ldrawString(),
        '1 4 0 0 0 1 0 0 0 1 0 0 0 1 6712 - 3001.dat',
        '0 !TEXMAP START PLANAR -10 0 -10 10 0 -10 -10 0 10 3001p01.png',
        '1 4 0 0 0 1 0 0 0 1 0 0 0 1 custom.dat',
        '0 !TEXMAP END',
        '0 FILE 6712 - 3001.dat',
        '0 Brick 2 x 4',
        '0 !LDRAW_ORG Unofficial_Part',
        '3 16 0 0 0 1 0 0 0 1 0',
        '0 FILE custom.dat',
        '0 !LDRAW_ORG Unofficial_Part',
        '1 16 0 0 0 1 0 0 0 1 0 0 0 1 6712 - 3001.dat',
        '0 !DATA 3001p01.png',
        '0 !: iVBORw0KGgo=',
    ]);

    $kept = Livewire::test(MakeCompliant::class)
        ->fillForm(['modelfile' => $upload])
        ->assertFormFieldVisible('remove_official')
        ->assertSee('Removes 6712 - 3001.dat, 3001p01.png from the MPD')
        ->call('make')
        ->assertSet('removed', []);
    expect(downloadedLines($kept))->toContain('0 FILE 6712 - 3001.dat', '0 !DATA 6712 - 3001p01.png');

    $replaced = Livewire::test(MakeCompliant::class)
        ->fillForm(['modelfile' => $upload])
        ->fillForm(['remove_official' => true])
        ->call('make')
        ->assertSet('removed', ['6712 - 3001.dat' => '3001.dat', '3001p01.png' => '3001p01.png'])
        ->assertSet('warnings', ['Embedded parts not in the LDraw library or on the Parts Tracker, check they still work with the current library: custom.dat']);

    expect(array_slice(downloadedLines($replaced), 9))->toBe([
        '1 4 0 0 0 1 0 0 0 1 0 0 0 1 3001.dat',
        '0 !TEXMAP START PLANAR -10 0 -10 10 0 -10 -10 0 10 3001p01.png',
        '1 4 0 0 0 1 0 0 0 1 0 0 0 1 6712 - custom.dat',
        '0 !TEXMAP END',
        '',
        '0 FILE 6712 - custom.dat',
        '0 !LDRAW_ORG Unofficial_Part',
        '1 16 0 0 0 1 0 0 0 1 0 0 0 1 3001.dat',
    ]);
});

it('updates embedded parts the Parts Tracker has changed when asked', function () {
    $subfile = Part::factory()->unofficial()->withBody('3 16 0 0 0 1 0 0 0 1 0')->create([
        'filename' => 'parts/s/33956s01.dat',
        'header' => '0 ~Subpart',
    ]);
    $part = Part::factory()->unofficial()->withBody('1 16 0 0 0 1 0 0 0 1 0 0 0 1 s\\33956s01.dat')->create([
        'filename' => 'parts/33956.dat',
        'header' => "0 Saddle\n0 Name: 33956.dat\n0 !LDRAW_ORG Unofficial_Part\n\n0 !HISTORY 2026-01-01 [jsmith] Split",
    ]);
    $part->subparts()->attach($subfile->id);
    Part::factory()->unofficial()->withBody('3 16 0 0 0 1 0 0 0 1 0')->create([
        'filename' => 'parts/33957.dat',
        'header' => '0 Bridle',
    ]);
    $upload = compliantUpload('6712.mpd', [
        '0 FILE main.ldr',
        '0 Author: Joe Smith [jsmith]',
        License::CC_BY_4->ldrawString(),
        '1 4 0 0 0 1 0 0 0 1 0 0 0 1 6712 - 33956.dat',
        '1 4 0 0 0 1 0 0 0 1 0 0 0 1 6712 - 33957.dat',
        '0 FILE 6712 - 33956.dat',
        '0 Saddle',
        '0 Name: 33956.dat',
        '0 !LDRAW_ORG Unofficial_Part',
        '3 16 0 0 0 1 0 0 0 1 0',
        '0 FILE 6712 - 33957.dat',
        '0 Bridle',
        '',
        '3  16 0 0 0 1 0 0 0 1 0',
    ]);

    Livewire::test(MakeCompliant::class)
        ->fillForm(['modelfile' => $upload])
        ->assertSee('Replaces 6712 - 33956.dat with the Parts Tracker version')
        ->call('make')
        ->assertSet('updated', []);

    $component = Livewire::test(MakeCompliant::class)
        ->fillForm(['modelfile' => $upload])
        ->fillForm(['update_unofficial' => true])
        ->call('make')
        ->assertSet('updated', ['6712 - 33956.dat'])
        ->assertSet('embedded', ['s\\33956s01.dat']);

    expect(array_slice(downloadedLines($component), 12))->toBe([
        '0 FILE 6712 - 33956.dat',
        '0 Saddle',
        '0 Name: 33956.dat',
        '0 !LDRAW_ORG Unofficial_Part',
        '',
        '0 !HISTORY 2026-01-01 [jsmith] Split',
        '',
        '1 16 0 0 0 1 0 0 0 1 0 0 0 1 6712 - s\\33956s01.dat',
        '',
        '0 FILE 6712 - 33957.dat',
        '0 Bridle',
        '',
        '3  16 0 0 0 1 0 0 0 1 0',
        '',
        '0 FILE 6712 - s\\33956s01.dat',
        '0 ~Subpart',
        '',
        '3 16 0 0 0 1 0 0 0 1 0',
    ]);
});

it('keeps embedded subfiles with the set prefix after their folder and does not include them again when updating', function () {
    $subfile = Part::factory()->unofficial()->withBody('3 16 0 0 0 1 0 0 0 1 0')->create([
        'filename' => 'parts/s/33956s01.dat',
        'header' => '0 ~Subpart',
    ]);
    $part = Part::factory()->unofficial()->withBody('1 16 0 0 0 1 0 0 0 1 0 0 0 1 s\\33956s01.dat')->create([
        'filename' => 'parts/33956.dat',
        'header' => "0 Saddle\n0 Name: 33956.dat\n0 !LDRAW_ORG Unofficial_Part\n\n0 !HISTORY 2026-01-01 [jsmith] Split",
    ]);
    $part->subparts()->attach($subfile->id);
    $upload = compliantUpload('6712.mpd', [
        '0 FILE main.ldr',
        '0 Author: Joe Smith [jsmith]',
        License::CC_BY_4->ldrawString(),
        '1 4 0 0 0 1 0 0 0 1 0 0 0 1 6712 - 33956.dat',
        '0 FILE 6712 - 33956.dat',
        '0 Saddle',
        '0 Name: 33956.dat',
        '0 !LDRAW_ORG Unofficial_Part',
        '1 16 0 0 0 1 0 0 0 1 0 0 0 1 s\\6712 - 33956s01.dat',
        '0 FILE s\\6712 - 33956s01.dat',
        '0 ~Subpart',
        '3 16 0 0 0 1 0 0 0 1 0',
    ]);

    $component = Livewire::test(MakeCompliant::class)
        ->fillForm(['modelfile' => $upload])
        ->fillForm(['update_unofficial' => true])
        ->call('make')
        ->assertSet('updated', ['6712 - 33956.dat'])
        ->assertSet('embedded', [])
        ->assertSet('warnings', []);

    expect(array_slice(downloadedLines($component), 11))->toBe([
        '0 FILE 6712 - 33956.dat',
        '0 Saddle',
        '0 Name: 33956.dat',
        '0 !LDRAW_ORG Unofficial_Part',
        '',
        '0 !HISTORY 2026-01-01 [jsmith] Split',
        '',
        '1 16 0 0 0 1 0 0 0 1 0 0 0 1 s\\6712 - 33956s01.dat',
        '',
        '0 FILE s\\6712 - 33956s01.dat',
        '0 ~Subpart',
        '3 16 0 0 0 1 0 0 0 1 0',
    ]);
});

it('includes the unofficial part a moved part moved to', function () {
    Part::factory()->official()->withBody('1 16 0 0 0 1 0 0 0 1 0 0 0 1 33956.dat')->create([
        'filename' => 'parts/100.dat',
        'category' => PartCategory::Moved,
    ]);
    Part::factory()->unofficial()->create(['filename' => 'parts/33956.dat', 'header' => '0 Part']);

    Livewire::test(MakeCompliant::class)
        ->fillForm(['modelfile' => compliantUpload('6712.ldr', ['1 4 0 0 0 1 0 0 0 1 0 0 0 1 100.dat'])])
        ->call('make')
        ->assertSet('moved', ['100.dat' => '33956.dat'])
        ->assertSet('embedded', ['33956.dat']);
});
