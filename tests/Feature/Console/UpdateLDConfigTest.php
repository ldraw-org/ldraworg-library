<?php

use App\Services\LDConfig\LDCfgaltGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake();
    Queue::fake();
    Http::preventStrayRequests();
});

it('regenerates LDCfgalt from LDConfig', function () {
    Storage::put('library/official/LDConfig.ldr', ldconfigText());

    $this->artisan('lib:update-ldconfig')->assertSuccessful();

    expect(Storage::get('library/official/LDCfgalt.ldr'))->toBe(app(LDCfgaltGenerator::class)->generate(ldconfigText()));
});
