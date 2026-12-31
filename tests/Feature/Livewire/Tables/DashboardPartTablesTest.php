<?php

use App\Enums\EventType;
use App\Enums\PartCategory;
use App\Enums\PartStatus;
use App\Enums\PartType;
use App\Enums\VoteType;
use App\Livewire\Tables\PartReadyForAdminTable;
use App\Livewire\Tables\PartsReadyForUserTable;
use App\Livewire\Tables\StickerShortcutsReadyForAdminTable;
use App\Livewire\Tables\UserPartEventsTable;
use App\Models\Part\Part;
use App\Models\Part\PartEvent;
use App\Models\User;
use App\Models\Vote;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function dashboardPart(PartStatus $status, array $attributes = [], ?Part $subpart = null): Part
{
    $part = Part::factory()->unofficial()->create([
        'type' => PartType::Part,
        'category' => PartCategory::Brick,
        'part_status' => $status,
        ...$attributes,
    ]);
    if (!is_null($subpart)) {
        $part->subparts()->attach($subpart);
    }

    return $part;
}

it('lists parts the user can vote on, directly or through nested subparts, unless one has errors', function () {
    $user = User::factory()->create();

    $votable = dashboardPart(PartStatus::Needs2MoreVotes);
    $parent = dashboardPart(PartStatus::Certified, subpart: $votable);
    $grandparent = dashboardPart(PartStatus::Certified, subpart: $parent);

    $voted = dashboardPart(PartStatus::Needs1MoreVote);
    Vote::factory()->create(['user_id' => $user->id, 'part_id' => $voted->id, 'vote_type' => VoteType::Certify]);
    $parentOfVoted = dashboardPart(PartStatus::Certified, subpart: $voted);

    $held = dashboardPart(PartStatus::ErrorsFound);
    $parentOfHeld = dashboardPart(PartStatus::Needs2MoreVotes, subpart: $held);
    $grandparentOfHeld = dashboardPart(PartStatus::Needs2MoreVotes, subpart: $parentOfHeld);

    $this->actingAs($user);

    Livewire::test(PartsReadyForUserTable::class)
        ->assertCanSeeTableRecords([$votable, $parent, $grandparent])
        ->assertCanNotSeeTableRecords([$voted, $parentOfVoted, $held, $parentOfHeld, $grandparentOfHeld])
        ->assertCountTableRecords(3);
});

it('lists shortcuts for admins only when every nested subpart is certified', function () {
    $this->actingAs(User::factory()->create());
    $shortcut = ['category' => PartCategory::StickerShortcut];

    $ready = dashboardPart(PartStatus::Needs2MoreVotes, $shortcut, dashboardPart(PartStatus::Certified));
    $uncertified = dashboardPart(PartStatus::Certified, subpart: dashboardPart(PartStatus::Needs1MoreVote));
    $waiting = dashboardPart(PartStatus::Needs2MoreVotes, $shortcut, $uncertified);

    Livewire::test(StickerShortcutsReadyForAdminTable::class)
        ->assertCanSeeTableRecords([$ready])
        ->assertCanNotSeeTableRecords([$waiting])
        ->assertCountTableRecords(1);
});

it('lists parts awaiting admin review that are ready for admin', function () {
    $this->actingAs(User::factory()->create());

    $ready = dashboardPart(PartStatus::AwaitingAdminReview, ['ready_for_admin' => true]);
    dashboardPart(PartStatus::AwaitingAdminReview, ['ready_for_admin' => false]);
    dashboardPart(PartStatus::Certified, ['ready_for_admin' => true]);
    Part::factory()->official()->create(['type' => PartType::Part, 'part_status' => PartStatus::Official]);

    Livewire::test(PartReadyForAdminTable::class)
        ->assertCanSeeTableRecords([$ready])
        ->assertCountTableRecords(1);
});

it('lists the unofficial events of others on parts the user submitted', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $mine = dashboardPart(PartStatus::Needs2MoreVotes);
    $theirs = dashboardPart(PartStatus::Needs2MoreVotes);
    $event = fn (Part $part, User $author, EventType $type): PartEvent => PartEvent::create([
        'part_id' => $part->id,
        'user_id' => $author->id,
        'event_type' => $type,
    ]);

    $own = $event($mine, $user, EventType::Submit);
    $comment = $event($mine, $other, EventType::Comment);
    $event($theirs, $other, EventType::Submit);
    // Commenting on a part does not make it the user's submit
    $event($theirs, $user, EventType::Comment);

    $this->actingAs($user);

    Livewire::test(UserPartEventsTable::class)
        ->assertCanSeeTableRecords([$comment])
        ->assertCanNotSeeTableRecords([$own])
        ->assertCountTableRecords(1);
});

it('filters the parts the user can vote on by whether they fix an official part', function () {
    $this->actingAs(User::factory()->create());

    $new = dashboardPart(PartStatus::Needs2MoreVotes);
    $fix = dashboardPart(PartStatus::Needs2MoreVotes);
    Part::factory()->official()->create(['part_status' => PartStatus::Official, 'unofficial_part_id' => $fix->id]);

    Livewire::test(PartsReadyForUserTable::class)
        ->assertCanSeeTableRecords([$new, $fix])
        ->filterTable('exclude_fixes', true)
        ->assertCanSeeTableRecords([$new])
        ->assertCanNotSeeTableRecords([$fix])
        ->filterTable('exclude_fixes', false)
        ->assertCanSeeTableRecords([$fix])
        ->assertCanNotSeeTableRecords([$new]);
});
