<?php

use App\Models\Part\Part;
use App\Models\Part\PartRelease;
use App\Services\Check\Enums\PartWarning;
use App\Services\Part\Release\PartReleaser;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('gives the official part the check messages of its fix, keeping dismissed ones dismissed', function () {
    $official = Part::factory()->official()->withFix()->create(['filename' => 'parts/3001.dat']);
    $official->check_messages()->create(['check' => PartWarning::WarningLicense]);
    $fix = $official->unofficial_part;
    $fix->check_messages()->create(['check' => PartWarning::WarningStickerColor, 'admin_override' => true]);

    invade(app(PartReleaser::class))->releaseFix($fix->fresh(), PartRelease::factory()->create());

    expect($official->check_messages()->sole())
        ->check->toBe(PartWarning::WarningStickerColor)
        ->admin_override->toBeTrue();
});
