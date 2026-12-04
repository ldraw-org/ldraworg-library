<?php

use App\Livewire\Omr\OmrModel\MakeCompliant;
use App\Models\Omr\Set;
use App\Models\Omr\Theme;
use App\Models\Part\Part;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    Theme::create(['id' => 1, 'name' => 'Western']);
    Set::create(['number' => '6712-1', 'name' => 'Sheriff\'s Showdown', 'year' => 1997, 'rb_url' => '', 'theme_id' => 1]);
    Part::factory()->official()->create(['filename' => 'parts/3001.dat']);
});

/**
 * @param list<string> $lines
 */
function compliantUpload(string $filename, array $lines): UploadedFile
{
    return UploadedFile::fake()->createWithContent($filename, implode("\r\n", $lines) . "\r\n");
}

/**
 * The details a user fills in, for a file named after nothing the form can look up.
 *
 * @param array<string, mixed> $overrides
 * @return array<string, mixed>
 */
function compliantForm(UploadedFile $file, array $overrides = []): array
{
    return [
        'modelfile' => $file,
        'set_number' => '6712',
        'set_name' => 'Sheriff\'s Showdown',
        'theme' => 'Western',
        'author_name' => 'Joe Smith',
        'author_username' => 'jsmith',
        'embed_unofficial' => true,
        ...$overrides,
    ];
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

it('fills the set, theme and author from the uploaded file', function () {
    Livewire::test(MakeCompliant::class)
        ->fillForm(['modelfile' => compliantUpload('6712 - Main.ldr', [
            '0 Main',
            '0 Author: Willy Tschager [Holly-Wood]',
            '1 4 0 0 0 1 0 0 0 1 0 0 0 1 3001.dat',
        ])])
        ->assertSchemaStateSet([
            'set_number' => '6712',
            'set_name' => 'Sheriff\'s Showdown',
            'theme' => 'Western',
            'author_name' => 'Willy Tschager',
            'author_username' => 'Holly-Wood',
        ]);
});

it('fills the author from the signed in user when the file has none', function () {
    $this->actingAs(User::factory()->create(['name' => 'jsmith', 'realname' => 'Joe Smith']));

    Livewire::test(MakeCompliant::class)
        ->fillForm(['modelfile' => compliantUpload('model.ldr', ['1 4 0 0 0 1 0 0 0 1 0 0 0 1 3001.dat'])])
        ->assertSchemaStateSet(['author_name' => 'Joe Smith', 'author_username' => 'jsmith']);
});

it('fills the set name and theme when a set number is typed', function () {
    Livewire::test(MakeCompliant::class)
        ->fillForm(['set_number' => '6712'])
        ->assertSchemaStateSet(['set_name' => 'Sheriff\'s Showdown', 'theme' => 'Western']);
});

it('renames the files and rewrites the model headers', function () {
    $component = Livewire::test(MakeCompliant::class)
        ->fillForm(compliantForm(compliantUpload('western.mpd', [
            '0 FILE main.ldr',
            '0 Untitled',
            '0 Name: main.ldr',
            '0 Author: LDraw',
            '0 Unofficial Model',
            '0 !KEYWORDS western, sheriff',
            '0 !HISTORY 2011-08-01 [jsmith] Initial creation',
            '',
            '1 0 0 0 0 1 0 0 0 1 0 0 0 1 Horse.ldr',
            '1 0 0 0 0 1 0 0 0 1 0 0 0 1 horse.LDR',
            '0 STEP',
            '0 FILE Horse.ldr',
            '0 Horse',
            '0 Author: Willy Tschager [Holly-Wood]',
            '0 !LDRAW_ORG Model',
            '0 // the saddle comes next',
            '1 4 0 0 0 1 0 0 0 1 0 0 0 1 3001.dat',
        ])))
        ->call('make')
        ->assertHasNoFormErrors()
        ->assertFileDownloaded('6712 - Sheriff\'s Showdown.mpd')
        ->assertSet('renamed', ['main.ldr' => '6712 - main.ldr', 'Horse.ldr' => '6712 - Horse.ldr'])
        ->assertSet('warnings', []);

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
        '0 STEP',
        '',
        '0 FILE 6712 - Horse.ldr',
        '0 Horse',
        '0 Name: 6712 - Horse.ldr',
        '0 Author: Willy Tschager [Holly-Wood]',
        '0 !LDRAW_ORG Model',
        '0 !LICENSE Licensed under CC BY 4.0 : see CAreadme.txt',
        '',
        '0 !THEME Western',
        '',
        '0 // the saddle comes next',
        '1 4 0 0 0 1 0 0 0 1 0 0 0 1 3001.dat',
    ]);
});

it('wraps a single model file and names the MPD with the qualifier and sub model', function () {
    $component = Livewire::test(MakeCompliant::class)
        ->fillForm(compliantForm(
            compliantUpload('6901-2.ldr', ['1 4 0 0 0 1 0 0 0 1 0 0 0 1 3001.dat']),
            ['set_number' => '6901-2', 'set_name' => 'Space Plane', 'sub_model_name' => 'Rover', 'theme' => ''],
        ))
        ->call('make')
        ->assertFileDownloaded('6901-2 - Space Plane - Rover.mpd');

    expect(downloadedLines($component))->toBe([
        '0 FILE 6901-2 - Main.ldr',
        '0 Main',
        '0 Name: 6901-2 - Main.ldr',
        '0 Author: Joe Smith [jsmith]',
        '0 !LDRAW_ORG Unofficial_Model',
        '0 !LICENSE Licensed under CC BY 4.0 : see CAreadme.txt',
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
        'header' => "0 Part\n0 Name: 33956.dat",
    ]);
    $part->subparts()->attach($subfile->id);

    $component = Livewire::test(MakeCompliant::class)
        ->fillForm(compliantForm(compliantUpload('model.ldr', [
            '1 4 0 0 0 1 0 0 0 1 0 0 0 1 33956.dat',
            '1 4 0 0 0 1 0 0 0 1 0 0 0 1 3001.dat',
        ])))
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
        ->fillForm(compliantForm(compliantUpload('model.ldr', [
            '1 4 0 0 0 1 0 0 0 1 0 0 0 1 33956.dat',
            '1 4 0 0 0 1 0 0 0 1 0 0 0 1 nosuchpart.dat',
        ]), ['embed_unofficial' => false]))
        ->call('make')
        ->assertSet('embedded', [])
        ->assertSet('warnings', [
            'Not found in the LDraw library or the Parts Tracker, use a substitute: nosuchpart.dat',
            'Unofficial parts must be included in the MPD: 33956.dat',
        ]);
});

it('warns about mirrored parts but not mirrored submodels', function () {
    Livewire::test(MakeCompliant::class)
        ->fillForm(compliantForm(compliantUpload('model.mpd', [
            '0 FILE main.ldr',
            '1 4 0 0 0 -1 0 0 0 1 0 0 0 1 3001.dat',
            '1 4 0 0 0 -1 0 0 0 1 0 0 0 1 half.ldr',
            '0 FILE half.ldr',
            '1 4 0 0 0 1 0 0 0 1 0 0 0 1 3001.dat',
        ])))
        ->call('make')
        ->assertSet('warnings', ['6712 - main.ldr has 1 mirrored part, mirroring is strongly discouraged']);
});

it('leaves a compliant file unchanged', function () {
    $made = downloadedLines(
        Livewire::test(MakeCompliant::class)
            ->fillForm(compliantForm(compliantUpload('model.mpd', [
                '0 FILE main.ldr',
                '0 !KEYWORDS western',
                '1 4 0 0 0 1 0 0 0 1 0 0 0 1 horse.ldr',
                '0 FILE horse.ldr',
                '1 4 0 0 0 1 0 0 0 1 0 0 0 1 3001.dat',
            ])))
            ->call('make')
    );

    $remade = Livewire::test(MakeCompliant::class)
        ->fillForm(compliantForm(compliantUpload('6712 - Sheriff\'s Showdown.mpd', $made)))
        ->call('make')
        ->assertSet('renamed', []);

    expect(downloadedLines($remade))->toBe($made);
});

it('refuses files that are not LDraw text files', function () {
    Livewire::test(MakeCompliant::class)
        ->fillForm(['modelfile' => UploadedFile::fake()->createWithContent('texture.png', uncompressedTexmapPng())])
        ->assertHasErrors(['data.modelfile']);
});
