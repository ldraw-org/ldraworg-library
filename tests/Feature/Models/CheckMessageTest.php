<?php

use App\Models\CheckMessage;
use App\Services\Check\CheckMessage as CheckResult;
use App\Services\Check\Enums\PartError;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('fills the line and value placeholders in a stored check message', function () {
    $message = CheckMessage::factory()->create([
        'check' => PartError::PointsColinear,
        'line_number' => 12,
        'value' => '0.5',
    ]);

    expect($message->fresh()->message())->toBe('Line 12, points are colinear (angle 0.5)');
});

it('fills the line and value placeholders in a check result', function () {
    $message = CheckResult::fromArray([
        'check' => PartError::NameTypeMismatch,
        'value' => 's\\3001s01.dat',
        'type' => 'Part',
    ]);

    expect($message->message())->toBe('Path in Name: (s\\3001s01.dat) is invalid for !LDRAW_ORG part type (Part)');
});
