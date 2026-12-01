<?php

use App\Livewire\Tracker\PartFileCheck;
use App\Models\Part\Part;
use App\Services\Check\CheckMessage;
use App\Services\Check\Enums\PartError;
use App\Models\LdrawColour;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;

uses(RefreshDatabase::class);

/**
 * @param list<string> $body
 */
function checkedPartUpload(string $filename, array $body = []): UploadedFile
{
    User::factory()->create(['name' => 'TestUser', 'realname' => 'Test User']);

    return UploadedFile::fake()->createWithContent($filename, implode("\r\n", [
        '0 Brick  2 x  4',
        '0 Name: 3001.dat',
        '0 Author: Test User [TestUser]',
        '0 !LDRAW_ORG Unofficial_Part',
        '0 !LICENSE Licensed under CC BY 4.0 : see CAreadme.txt',
        ...$body,
    ]));
}

it('is open to guests and linked from the tracker menu', function () {
    $this->get(route('tracker.file-check'))
        ->assertOk()
        ->assertSee(route('tracker.file-check'), false);
});

it('shows the check results for an uploaded part file', function () {
    $component = Livewire::test(PartFileCheck::class)
        ->fillForm(['partfile' => checkedPartUpload('3001a.dat')])
        ->assertSet('checkedFilename', '3001a.dat')
        ->assertSee('does not match submitted filename');

    expect($component->get('messages')->map(fn (CheckMessage $message) => $message->check))
        ->toContain(PartError::NameAndFilenameNotEqual);
});

it('does not save the checked file', function () {
    Livewire::test(PartFileCheck::class)
        ->fillForm(['partfile' => checkedPartUpload('3001.dat')]);

    expect(Part::count())->toBe(0);
});

it('refuses files that are not LDraw text files', function () {
    Livewire::test(PartFileCheck::class)
        ->fillForm(['partfile' => UploadedFile::fake()->createWithContent('texture.png', uncompressedTexmapPng())])
        ->assertHasErrors(['data.partfile'])
        ->assertSet('messages', null);
});

it('fixes the fixable errors and downloads the fixed file', function () {
    LdrawColour::factory()->create(['code' => '16']);

    $component = Livewire::test(PartFileCheck::class)
        ->fillForm(['partfile' => checkedPartUpload('3001.dat', ['3 16 0.123456 0 0 0 1 0 -1 0 0'])])
        ->assertSee('1 error can be fixed automatically')
        ->call('processFile')
        ->assertFileDownloaded('3001.dat')
        ->assertSee('3001.dat after fixing');

    expect($component->get('fixedMessages')->map(fn (CheckMessage $message) => $message->check))
        ->not->toContain(PartError::DecimalPrecision);
});

it('keeps a file with thousands of line errors small in its state', function () {
    LdrawColour::factory()->create(['code' => '16']);
    $lines = array_map(fn (int $i): string => "3 16 0.123456 {$i} 0 0 1 0 -1 0 0", range(1, 120));

    $component = Livewire::test(PartFileCheck::class)
        ->fillForm(['partfile' => checkedPartUpload('3001.dat', $lines)])
        ->assertSee('…and 70 more')
        ->assertSee('120 errors can be fixed automatically')
        ->call('processFile')
        ->assertFileDownloaded('3001.dat');

    expect($component->get('messages')->where('check', PartError::DecimalPrecision))->toHaveCount(50);
});

it('offers no fix when no error can be fixed', function () {
    Livewire::test(PartFileCheck::class)
        ->fillForm(['partfile' => checkedPartUpload('3001a.dat')])
        ->assertDontSee('Fix errors and download')
        ->call('processFile')
        ->assertNoFileDownloaded()
        ->assertSet('fixedMessages', null);
});

it('optimizes the polygons when ticked and downloads the optimized file', function () {
    LdrawColour::factory()->create(['code' => '16']);
    $upload = checkedPartUpload('3001.dat', ['4 16 0 0 0 1 0 0 1 1 0 0 1 0', '4 16 1 0 0 2 0 0 2 1 0 1 1 0']);

    Livewire::test(PartFileCheck::class)
        ->fillForm(['partfile' => $upload])
        ->assertDontSee('Optimize and download')
        ->fillForm(['optimize' => true])
        ->assertSee('Optimize and download')
        ->call('processFile')
        ->assertFileDownloaded('3001.dat', implode("\r\n", [
            '0 Brick  2 x  4',
            '0 Name: 3001.dat',
            '0 Author: Test User [TestUser]',
            '0 !LDRAW_ORG Unofficial_Part',
            '0 !LICENSE Licensed under CC BY 4.0 : see CAreadme.txt',
            '4 16 0 0 0 2 0 0 2 1 0 0 1 0',
        ]) . "\r\n")
        ->assertSee('3001.dat after optimizing');
});

it('fixes the errors before optimizing the polygons', function () {
    LdrawColour::factory()->create(['code' => '16']);
    LdrawColour::factory()->create(['code' => '24']);
    // Only once colour 24 is fixed to 16 can the two quads merge
    $upload = checkedPartUpload('3001.dat', ['4 24 0 0 0 1 0 0 1 1 0 0 1 0', '4 16 1 0 0 2 0 0 2 1 0 1 1 0']);

    Livewire::test(PartFileCheck::class)
        ->fillForm(['partfile' => $upload, 'optimize' => true])
        ->assertSee('Fix errors, optimize and download')
        ->call('processFile')
        ->assertFileDownloaded('3001.dat', implode("\r\n", [
            '0 Brick  2 x  4',
            '0 Name: 3001.dat',
            '0 Author: Test User [TestUser]',
            '0 !LDRAW_ORG Unofficial_Part',
            '0 !LICENSE Licensed under CC BY 4.0 : see CAreadme.txt',
            '4 16 0 0 0 2 0 0 2 1 0 0 1 0',
        ]) . "\r\n")
        ->assertSee('3001.dat after fixing and optimizing');
});
