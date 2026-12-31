<?php

use App\Enums\PartCategory;
use App\Enums\PartStatus;
use App\Enums\PartType;
use App\Enums\VoteType;
use App\Jobs\CheckPart;
use App\Models\LdrawColour;
use App\Models\Part\Part;
use App\Models\Vote;
use App\Services\Check\Enums\PartAutomatedHold;
use App\Services\Check\Enums\PartError;
use App\Services\Check\Enums\PartWarning;
use App\Services\Part\ToggleManualHold;
use App\Services\Part\Validator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

/**
 * @param list<VoteType> $votes
 */
function partWithVotes(array $votes, array $attributes = []): Part
{
    $part = Part::factory()->unofficial()->create([
        'type' => PartType::Part,
        'category' => PartCategory::Brick,
        ...$attributes,
    ]);
    foreach ($votes as $vote) {
        Vote::factory()->create(['part_id' => $part->id, 'vote_type' => $vote]);
    }

    return $part->refresh();
}

it('sets the status from the votes', function (array $votes, PartStatus $status) {
    // Starts from errors found, as every other status has to be reachable once the errors are gone
    $part = partWithVotes($votes, ['part_status' => PartStatus::ErrorsFound]);

    $part->updatePartStatus();

    expect($part->refresh()->part_status)->toBe($status);
})->with([
    'none' => [[], PartStatus::Needs2MoreVotes],
    'one certify' => [[VoteType::Certify], PartStatus::Needs1MoreVote],
    'one admin' => [[VoteType::AdminReview], PartStatus::Needs1MoreVote],
    'two certify' => [[VoteType::Certify, VoteType::Certify], PartStatus::AwaitingAdminReview],
    'admin and certify' => [[VoteType::AdminReview, VoteType::Certify], PartStatus::Needs1MoreVote],
    'admin and two certify' => [[VoteType::AdminReview, VoteType::Certify, VoteType::Certify], PartStatus::Certified],
    'fast track' => [[VoteType::AdminFastTrack], PartStatus::Certified],
    'fast track and hold' => [[VoteType::AdminFastTrack, VoteType::Hold], PartStatus::ErrorsFound],
]);

it('only counts errors, not warnings or automated holds, as errors found', function (PartError|PartWarning|PartAutomatedHold $check, PartStatus $status) {
    $part = partWithVotes([VoteType::AdminFastTrack], ['part_status' => PartStatus::Certified, 'marked_for_release' => true]);
    $part->check_messages()->create(['check' => $check]);

    $part->updatePartStatus();

    expect($part->refresh()->part_status)->toBe($status)
        ->and($part->marked_for_release)->toBe($status === PartStatus::Certified);
})->with([
    'error' => [PartError::BfcNotCcw, PartStatus::ErrorsFound],
    'warning' => [PartWarning::cases()[0], PartStatus::Certified],
    'automated hold' => [PartAutomatedHold::TrackerHasMissingSubfiles, PartStatus::Certified],
]);

it('updates the status when a check finds errors and when they are fixed', function () {
    LdrawColour::factory()->create(['code' => '16']);
    $part = partWithVotes([VoteType::Certify, VoteType::Certify], ['part_status' => PartStatus::AwaitingAdminReview, 'filename' => 'parts/3001.dat']);
    $line = '0 0 0 1 0 0 0 1 0 0 0 1 empty.dat';

    $part->body->update(['body' => "1 1000000 {$line}"]);
    app(Validator::class)->checkPart($part);
    expect($part->refresh()->part_status)->toBe(PartStatus::ErrorsFound)
        ->and($part->ready_for_admin)->toBeFalse();

    $part->body->update(['body' => "1 16 {$line}"]);
    app(Validator::class)->checkPart($part);
    expect($part->refresh()->part_status)->toBe(PartStatus::AwaitingAdminReview)
        ->and($part->ready_for_admin)->toBeTrue();
});

it('updates the status of a part and its subparts, and the holds of other users, when a manual hold is toggled', function () {
    $certified = ['part_status' => PartStatus::Certified];
    $subpart = partWithVotes([VoteType::AdminFastTrack], $certified);
    $part = partWithVotes([VoteType::AdminFastTrack], $certified);
    $otherUser = partWithVotes([VoteType::AdminFastTrack], $certified);
    $part->subparts()->attach($subpart);
    $otherUser->subparts()->attach($subpart);

    $hasSubfileHold = fn (): bool => $otherUser->check_messages()
        ->where('check', PartAutomatedHold::TrackerHasUncertifiedSubfiles)
        ->exists();

    app(ToggleManualHold::class)->handle($part);
    expect($part->refresh()->part_status)->toBe(PartStatus::ErrorsFound)
        ->and($subpart->refresh()->part_status)->toBe(PartStatus::ErrorsFound)
        ->and($otherUser->refresh()->manual_hold_flag)->toBeFalse()
        ->and($hasSubfileHold())->toBeTrue();

    // The check run for the other holds finds real errors in the bare factory parts
    Part::query()->each(fn (Part $p) => $p->check_messages()->delete());
    Queue::fake([CheckPart::class]);
    app(ToggleManualHold::class)->handle($part);
    expect($part->refresh()->part_status)->toBe(PartStatus::Certified)
        ->and($subpart->refresh()->part_status)->toBe(PartStatus::Certified);
    Queue::assertPushed(CheckPart::class, 1);
});

it('does not recheck related parts when a part stays uncertified', function () {
    Queue::fake([CheckPart::class]);
    $part = partWithVotes([]);
    partWithVotes([])->subparts()->attach($part);

    app(ToggleManualHold::class)->handle($part);

    expect($part->refresh()->part_status)->toBe(PartStatus::ErrorsFound);
    Queue::assertNotPushed(CheckPart::class);
});
