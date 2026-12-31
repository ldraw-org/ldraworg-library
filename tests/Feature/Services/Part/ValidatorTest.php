<?php

use App\Enums\PartCategory;
use App\Enums\PartType;
use App\Models\LdrawColour;
use App\Models\Part\Part;
use App\Services\Check\Enums\PartWarning;
use App\Services\Part\Validator as BaseValidator;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function invalidBodyLine(): string
{
    return '1 1000000 0 0 0 1 0 0 0 1 0 0 0 1 empty.dat';
}

it('check and saves error', function () {
    // Create a part with an error
    $part = Part::factory()
        ->withBody(invalidBodyLine())
        ->createQuietly([
            'type' => PartType::Part,
            'category' => PartCategory::Brick,
        ]);
    app(BaseValidator::class)->checkPart($part);
    expect($part->check_messages->count())->toBeGreaterThan(0);
});

it('updates unofficial can release', function () {
    // Create a part with an error
    $part = Part::factory()
        ->unofficial()
        ->withBody(invalidBodyLine())
        ->createQuietly([
            'type' => PartType::Part,
            'category' => PartCategory::Brick,
        ]);
    app(BaseValidator::class)->checkPart($part);
    expect($part->can_release)->toBeFalse();
});

it('does not update official can release', function () {
    // Create a part with an error
    $part = Part::factory()
        ->official()
        ->withBody(invalidBodyLine())
        ->createQuietly([
            'type' => PartType::Part,
            'category' => PartCategory::Brick,
        ]);
    app(BaseValidator::class)->checkPart($part);
    expect($part->can_release)->toBeTrue();
});

it('uses the new messages when the part already had its messages loaded', function () {
    LdrawColour::factory()->create(['code' => '16']);
    $part = Part::factory()
        ->unofficial()
        ->withBody(invalidBodyLine())
        ->createQuietly([
            'filename' => 'parts/3001.dat',
            'type' => PartType::Part,
            'category' => PartCategory::Brick,
        ]);
    $validator = app(BaseValidator::class);

    $validator->checkPart($part);
    expect($part->can_release)->toBeFalse();

    $part->body->update(['body' => '1 16 0 0 0 1 0 0 0 1 0 0 0 1 empty.dat']);
    $validator->checkPart($part);

    expect($part->check_messages->hasHoldableIssues())->toBeFalse()
        ->and($part->can_release)->toBeTrue();
});

it('keeps a warning dismissed when a recheck finds it again', function () {
    $part = Part::factory()->unofficial()->createQuietly([
        'filename' => 'parts/3001.dat',
        'description' => 'Brick 1 x  2',
        'type' => PartType::Part,
        'category' => PartCategory::Brick,
    ]);
    $validator = app(BaseValidator::class);
    $validator->checkPart($part);
    $warnings = $part->check_messages()->where('check', PartWarning::WarningDescriptionNumberSpaces);
    expect($warnings->sole()->admin_override)->toBeFalse();

    $warnings->update(['admin_override' => true]);
    $validator->checkPart($part);

    expect($warnings->sole()->admin_override)->toBeTrue()
        ->and($part->check_messages()->dismissed()->count())->toBe(1);
});

it('shows a dismissed warning again when its details change', function () {
    $body = '4 16 0 0 0 40 0 0 40 24 0 0 24 0';
    $attributes = ['type' => PartType::Part, 'category' => PartCategory::Brick];
    $base = Part::factory()->official()->withBody($body)->createQuietly(['filename' => 'parts/3004.dat', ...$attributes]);
    $part = Part::factory()->unofficial()->withBody('4 16 0 0 0 30 0 0 30 24 0 0 24 0')->createQuietly([
        'filename' => 'parts/3004p01.dat',
        'is_pattern' => true,
        'base_part_id' => $base->id,
        ...$attributes,
    ]);
    $validator = app(BaseValidator::class);
    $validator->checkPart($part);
    $warnings = $part->check_messages()->where('check', PartWarning::WarningBasePartMismatch);
    $warnings->update(['admin_override' => true]);

    $part->body->update(['body' => '4 16 0 0 0 20 0 0 20 24 0 0 24 0']);
    $validator->checkPart($part->fresh());

    expect($warnings->sole()->admin_override)->toBeFalse();
});
