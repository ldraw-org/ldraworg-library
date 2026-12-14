<?php

use App\Models\AltEdgeOverride;
use App\Services\LDConfig\LDCfgaltGenerator;
use App\Services\LDConfig\LDConfigFile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake();
});

it('writes the generated LDCfgalt and backs up a stored copy that differs', function () {
    Storage::put('library/official/LDConfig.ldr', ldconfigText());
    Storage::put('library/official/LDCfgalt.ldr', 'hand-made copy');

    app(LDConfigFile::class)->writeLdcfgalt();

    expect(Storage::get('library/official/LDCfgalt.ldr'))->toBe(app(LDCfgaltGenerator::class)->generate(ldconfigText()));
    $backups = Storage::allFiles('backup/files');
    expect($backups)->toHaveCount(1);
    expect($backups[0])->toEndWith('-LDCfgalt.ldr');
    expect(Storage::get($backups[0]))->toBe('hand-made copy');
});

it('uses the approved edge exceptions', function () {
    Storage::put('library/official/LDConfig.ldr', ldconfigText());
    AltEdgeOverride::factory()->create(['code' => 1, 'edge' => '#ABCDEF']);

    app(LDConfigFile::class)->writeLdcfgalt();

    expect(Storage::get('library/official/LDCfgalt.ldr'))->toContain('VALUE #1E5AA8 EDGE #ABCDEF');
});

it('starts with the edges kept from the hand-made LDCfgalt as approved exceptions', function () {
    expect(app(LDConfigFile::class)->overrides())->toBe([
        296 => '#C6C6C6',
        342 => '#575450',
        10070 => '#2E1804',
        10072 => '#494949',
        10150 => '#B1B3B2',
        10151 => '#E0E0E0',
        10288 => '#001407',
        10320 => '#3D0009',
        10330 => '#59593A',
        30054 => '#660000',
    ]);
});

it('makes no backup when the stored LDCfgalt is already up to date', function () {
    Storage::put('library/official/LDConfig.ldr', ldconfigText());
    Storage::put('library/official/LDCfgalt.ldr', app(LDCfgaltGenerator::class)->generate(ldconfigText()));

    app(LDConfigFile::class)->writeLdcfgalt();

    expect(Storage::allFiles('backup/files'))->toBe([]);
});

it('writes no LDCfgalt without an LDConfig', function () {
    app(LDConfigFile::class)->writeLdcfgalt();

    expect(Storage::exists('library/official/LDCfgalt.ldr'))->toBeFalse();
});
