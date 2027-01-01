<?php

use App\Enums\EventType;
use App\Enums\PartStatus;
use App\Enums\Permission;
use App\Enums\VoteType;
use App\Livewire\Part\Show;
use App\Models\Part\Part;
use App\Models\Part\PartEvent;
use App\Models\User;
use App\Models\Vote;
use App\Services\Check\Contracts\CheckItem;
use App\Services\Check\Enums\PartAutomatedHold;
use App\Services\Check\Enums\PartError;
use App\Services\Check\Enums\PartWarning;
use App\View\Components\Part\StatusSummary;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

/**
 * @param list<CheckItem> $checks
 */
function partWithChecks(array $checks, array $attributes = []): Part
{
    $part = Part::factory()->unofficial()->create($attributes);
    foreach ($checks as $check) {
        $part->check_messages()->create(['check' => $check]);
    }

    return $part->refresh();
}

it('counts each kind of blocking issue in the heading', function () {
    $part = partWithChecks([
        PartError::DecimalPrecision,
        PartError::DecimalPrecision,
        PartAutomatedHold::TrackerHasUncertifiedSubfiles,
        PartWarning::WarningLicense,
    ], ['manual_hold_flag' => true]);
    Vote::factory()->create(['part_id' => $part->id, 'vote_type' => VoteType::Hold]);
    Vote::factory()->create(['part_id' => $part->id, 'vote_type' => VoteType::Certify]);

    $summary = new StatusSummary($part->refresh());

    expect($summary->count)->toBe('4 issues')
        ->and($summary->heading)->toBe('prevent this part from being accepted')
        ->and($summary->breakdown)->toBe('1 reviewer hold · 1 admin hold · 1 error · 1 automated hold · 1 warning');
});

it('does not say warnings alone prevent acceptance', function () {
    $summary = new StatusSummary(partWithChecks([PartWarning::WarningLicense]));

    expect($summary->hasBlockingIssues)->toBeFalse()
        ->and($summary->count)->toBe('1 warning')
        ->and($summary->heading)->toBe('found on this part');
});

it('is left out when the part has no issues', function () {
    expect((new StatusSummary(partWithChecks([])))->shouldRender())->toBeFalse();
});

it('links a reviewer hold to the reviewer\'s latest hold event', function () {
    $part = partWithChecks([]);
    $reviewer = User::factory()->create();
    Vote::factory()->create(['part_id' => $part->id, 'user_id' => $reviewer->id, 'vote_type' => VoteType::Hold]);
    [, $latest] = collect([2, 1])->map(fn (int $daysAgo): PartEvent => PartEvent::create([
        'part_id' => $part->id,
        'user_id' => $reviewer->id,
        'event_type' => EventType::Review,
        'vote_type' => VoteType::Hold,
        'comment' => 'Held',
        'created_at' => now()->subDays($daysAgo),
    ]))->all();

    Livewire::test(Show::class, ['part' => $part->refresh()])
        ->assertSee('Reviewer hold')
        ->assertSeeHtml("href=\"#part-event-{$latest->id}\"")
        ->assertSeeHtml("id=\"part-event-{$latest->id}\"");
});

it('lists the lines, subfiles and missing files behind the issues', function () {
    $part = partWithChecks([
        PartAutomatedHold::TrackerHasUncertifiedSubfiles,
        PartAutomatedHold::TrackerHasMissingSubfiles,
    ], ['missing_parts' => ['s/missing01.dat']]);
    $part->check_messages()->create(['check' => PartError::DecimalPrecision, 'line_number' => 12, 'text' => '1 16 0.123456']);
    $subpart = Part::factory()->unofficial()->create(['part_status' => PartStatus::Needs2MoreVotes]);
    $part->subparts()->attach($subpart);

    Livewire::test(Show::class, ['part' => $part->refresh()])
        ->assertSee('Line 12: 1 16 0.123456')
        ->assertSee("{$subpart->filename} (Needs 2 More Votes)")
        ->assertSee('s/missing01.dat');
});

it('lists the lines behind a base part mismatch, if it has them', function () {
    $part = partWithChecks([]);
    $message = $part->check_messages()->create(['check' => PartWarning::WarningBasePartMismatch, 'text' => "first\nsecond"]);

    $issue = (new StatusSummary($part->fresh()))->issues->first();
    expect($issue['lines'])->toBe(['first', 'second'])->and($issue['linkText'])->toBe('View details');

    $message->update(['text' => null]);
    expect((new StatusSummary($part->fresh()))->issues->first()['linkText'])->toBeNull();
});

it('lets a user with the permission dismiss a warning and restore it', function () {
    $user = User::factory()->create();
    $user->givePermissionTo(Permission::PartWarningDismiss);
    $part = partWithChecks([PartWarning::WarningStickerColor, PartWarning::WarningLicense]);

    $page = Livewire::actingAs($user)->test(Show::class, ['part' => $part])
        ->assertSeeHtml("dismissWarning('warning.stickercolor')")
        ->assertDontSeeHtml("dismissWarning('warning.license')")
        ->call('dismissWarning', PartWarning::WarningStickerColor->value)
        ->assertSee('1 dismissed warning')
        ->assertSee(PartWarning::WarningStickerColor->message())
        ->assertSeeHtml("restoreWarning('warning.stickercolor')");

    $summary = new StatusSummary($part->fresh());
    expect($summary->issues->pluck('key')->all())->toBe([PartWarning::WarningLicense->value])
        ->and($summary->count)->toBe('1 warning')
        ->and($summary->dismissedWarnings->pluck('key')->all())->toBe([PartWarning::WarningStickerColor->value]);

    $page->call('restoreWarning', PartWarning::WarningStickerColor->value)
        ->assertDontSee('1 dismissed warning');
    expect((new StatusSummary($part->fresh()))->dismissedWarnings)->toBeEmpty();
});

it('shows dismissed warnings without the permission but does not let the user change them', function (string $action, bool $isDismissed) {
    $part = partWithChecks([]);
    $message = $part->check_messages()->create(['check' => PartWarning::WarningStickerColor, 'admin_override' => $isDismissed]);

    Livewire::actingAs(User::factory()->create())->test(Show::class, ['part' => $part])
        ->assertSee(PartWarning::WarningStickerColor->message())
        ->assertDontSeeHtml("{$action}('")
        ->call($action, PartWarning::WarningStickerColor->value)
        ->assertForbidden();

    expect($message->fresh()->admin_override)->toBe($isDismissed);
})->with([
    'dismiss' => ['dismissWarning', false],
    'restore' => ['restoreWarning', true],
]);

it('does not let even a Super Admin dismiss a warning that is not dismissable', function () {
    $part = partWithChecks([PartWarning::WarningLicense]);

    Livewire::actingAs(User::firstWhere('name', 'admin'))->test(Show::class, ['part' => $part])
        ->call('dismissWarning', PartWarning::WarningLicense->value)
        ->assertForbidden();

    expect($part->check_messages()->dismissed()->exists())->toBeFalse();
});
