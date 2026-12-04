<?php

use App\Enums\License;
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

it('renames the files and gives every model file the standard header and author', function () {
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
            '3 16 0 0 0 1 0 0 0 1 0',
        ])])
        ->fillForm(['sub_model_name' => 'Showdown'])
        ->call('make')
        ->assertHasNoFormErrors()
        ->assertFileDownloaded('6712 - Sheriff\'s Showdown - Showdown.mpd')
        ->assertSet('renamed', ['main.ldr' => '6712 - main.ldr', 'Horse.ldr' => '6712 - Horse.ldr', '33956.dat' => '6712 - 33956.dat'])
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
        '1 0 0 0 0 1 0 0 0 1 0 0 0 1 6712 - 33956.dat',
        '0 STEP',
        '',
        '0 FILE 6712 - Horse.ldr',
        '0 Horse',
        '0 Name: 6712 - Horse.ldr',
        '0 Author: Joe Smith [jsmith]',
        '0 !LDRAW_ORG Model',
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
        '3 16 0 0 0 1 0 0 0 1 0',
    ]);
});

it('wraps a single model file and keeps the set number qualifier', function () {
    $component = Livewire::test(MakeCompliant::class)
        ->fillForm(['modelfile' => compliantUpload('6901-2.ldr', ['1 4 0 0 0 1 0 0 0 1 0 0 0 1 3001.dat'])])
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
        'header' => "0 Part\n0 Name: 33956.dat",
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
