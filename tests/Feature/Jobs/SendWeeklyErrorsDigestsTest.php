<?php

use App\Enums\PartStatus;
use App\Enums\VoteType;
use App\Jobs\SendWeeklyErrorsDigests;
use App\Mail\WeeklyErrorsDigest;
use App\Models\Part\Part;
use App\Models\User;
use App\Models\Vote;
use App\Services\Check\Enums\PartError;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

it('queues one digest for each user with held parts', function () {
    Mail::fake();
    $held = User::factory()->create();
    Part::factory()->count(2)->for($held)->create(['part_status' => PartStatus::ErrorsFound]);
    Part::factory()->create(['part_status' => PartStatus::Needs2MoreVotes]);

    (new SendWeeklyErrorsDigests())->handle();

    Mail::assertQueuedCount(1);
    Mail::assertQueued(WeeklyErrorsDigest::class, fn (WeeklyErrorsDigest $mail): bool => $mail->hasTo($held->email));
});

it('skips accounts that do not belong to a real user', function (string $flag) {
    Mail::fake();
    $user = User::factory()->create([$flag => true]);
    Part::factory()->for($user)->create(['part_status' => PartStatus::ErrorsFound]);

    (new SendWeeklyErrorsDigests())->handle();

    Mail::assertNothingQueued();
})->with(['is_legacy', 'is_synthetic', 'is_ptadmin']);

it('skips users who turned digests off', function () {
    Mail::fake();
    $user = User::factory()->create(['mail_daily_digest' => false]);
    Part::factory()->for($user)->create(['part_status' => PartStatus::ErrorsFound]);

    (new SendWeeklyErrorsDigests())->handle();

    Mail::assertNothingQueued();
});

it('says why a part is held', function () {
    $user = User::factory()->create();
    $part = Part::factory()->for($user)->create(['part_status' => PartStatus::ErrorsFound, 'manual_hold_flag' => true]);
    Vote::factory()->create(['part_id' => $part->id, 'vote_type' => VoteType::Hold]);
    Vote::factory()->create(['part_id' => $part->id, 'vote_type' => VoteType::Certify]);
    // The same check failing on two lines is one error
    $part->check_messages()->create(['check' => PartError::DecimalPrecision, 'line_number' => 1]);
    $part->check_messages()->create(['check' => PartError::DecimalPrecision, 'line_number' => 2]);
    $part->check_messages()->create(['check' => PartError::BfcNotCcw]);

    (new WeeklyErrorsDigest($user))->assertSeeInHtml('1 reviewer hold · 1 admin hold · 2 errors');
});

it('lists only the held parts of the user', function () {
    $user = User::factory()->create();
    $held = Part::factory()->count(2)->for($user)->create(['part_status' => PartStatus::ErrorsFound]);
    $certified = Part::factory()->for($user)->create(['part_status' => PartStatus::Certified]);
    $otherUsersPart = Part::factory()->create(['part_status' => PartStatus::ErrorsFound]);

    $mail = new WeeklyErrorsDigest($user);

    foreach ($held as $part) {
        $mail->assertSeeInHtml($part->filename)
            ->assertSeeInHtml(route('parts.show', $part));
    }
    $mail->assertSeeInHtml('You have 2 parts')
        ->assertDontSeeInHtml($certified->filename)
        ->assertDontSeeInHtml($otherUsersPart->filename);
});
