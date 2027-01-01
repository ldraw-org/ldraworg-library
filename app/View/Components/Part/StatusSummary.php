<?php

namespace App\View\Components\Part;

use App\Collections\CheckMessageCollection;
use App\Enums\LibraryIcon;
use App\Enums\VoteType;
use App\Models\Part\Part;
use App\Models\Vote;
use App\Services\Check\Enums\CheckType;
use App\Services\Check\Enums\PartAutomatedHold;
use App\Services\Check\Enums\PartWarning;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\View\Component;

/**
 * The holds, errors and warnings on a part, one row each, under a heading that counts them. Dismissed
 * warnings are not counted and are listed on their own.
 *
 * @phpstan-type Issue array{
 *     key: string,
 *     label: string,
 *     icon: LibraryIcon,
 *     isWarning: bool,
 *     isDismissable: bool,
 *     text: string,
 *     linkText: ?string,
 *     url: ?string,
 *     lines: list<string>,
 *     moreLines: int,
 *     parts: iterable<Part>,
 * }
 */
class StatusSummary extends Component
{
    /** @var Collection<int, Issue> */
    public readonly Collection $issues;
    /** @var Collection<int, Issue> */
    public readonly Collection $dismissedWarnings;
    public readonly bool $canDismissWarnings;
    public readonly bool $hasBlockingIssues;
    public readonly string $count;
    public readonly string $heading;
    public readonly string $breakdown;

    public function __construct(public Part $part)
    {
        $messages = $part->check_messages->withoutDismissed();
        $this->issues = collect([
            ...$this->voteHolds(),
            ...$this->adminHold(),
            ...$this->checkIssues($messages, CheckType::Error),
            ...$this->checkIssues($messages, CheckType::TrackerHold),
            ...$this->checkIssues($messages, CheckType::Warning),
        ]);
        $this->dismissedWarnings = collect($this->checkIssues($part->check_messages->dismissed(), CheckType::Warning));
        $this->canDismissWarnings = Auth::user()?->can('dismissWarning', $part) ?? false;

        $blockingCount = $this->issues->where('isWarning', false)->count();
        $this->hasBlockingIssues = $blockingCount > 0;
        $this->count = $this->hasBlockingIssues
            ? $this->counted('issue', $blockingCount)
            : $this->counted('warning', $this->issues->count());
        $this->heading = match (true) {
            !$this->hasBlockingIssues || $part->isOfficial() => 'found on this part',
            $blockingCount === 1 => 'prevents this part from being accepted',
            default => 'prevent this part from being accepted',
        };
        $this->breakdown = $this->issues
            ->countBy('label')
            ->map(fn (int $count, string $label): string => $this->counted(Str::lower($label), $count))
            ->implode(' · ');
    }

    public function shouldRender(): bool
    {
        return $this->issues->isNotEmpty() || $this->dismissedWarnings->isNotEmpty();
    }

    public function render(): View|Closure|string
    {
        return view('components.part.status-summary');
    }

    /** @return list<Issue> */
    private function voteHolds(): array
    {
        if ($this->part->isOfficial()) {
            return [];
        }

        return $this->part->votes
            ->where('vote_type', VoteType::Hold)
            ->map(function (Vote $vote): array {
                $event = $this->part->orderedEvents()
                    ->unofficial()
                    ->where('user_id', $vote->user_id)
                    ->where('vote_type', VoteType::Hold)
                    ->last();

                return $this->issue(
                    "vote-{$vote->id}",
                    'Reviewer hold',
                    $vote->user->author_string,
                    linkText: is_null($event) ? null : 'View vote',
                    url: is_null($event) ? null : "#part-event-{$event->id}",
                );
            })
            ->values()
            ->all();
    }

    /** @return list<Issue> */
    private function adminHold(): array
    {
        return $this->part->manual_hold_flag
            ? [$this->issue('admin-hold', 'Admin hold', 'Placed on hold by an admin')]
            : [];
    }

    /** @return list<Issue> */
    private function checkIssues(CheckMessageCollection $messages, CheckType $type): array
    {
        $label = match ($type) {
            CheckType::Error => 'Error',
            CheckType::TrackerHold => 'Automated hold',
            CheckType::Warning => 'Warning',
        };
        $icon = match ($type) {
            CheckType::Error => LibraryIcon::Issue,
            CheckType::TrackerHold => LibraryIcon::AutomatedHold,
            CheckType::Warning => LibraryIcon::Alert,
        };
        $checks = $messages->messageArray()->get($type->value)['checks'] ?? [];

        return collect($checks)
            ->map(fn (array $item): array => $this->issue(
                $item['check']->value,
                $label,
                $item['check']->isMultiLine() ? $item['check']->multiLineHeader() : $item['message'],
                $icon,
                $type === CheckType::Warning,
                $item['check']->isDismissable(),
                ...match ($item['check']) {
                    PartAutomatedHold::TrackerHasUncertifiedSubfiles => [
                        'linkText' => 'View subfiles',
                        'parts' => $this->part->uncertified_subparts(),
                    ],
                    PartAutomatedHold::TrackerHasMissingSubfiles => [
                        'linkText' => 'View missing files',
                        'lines' => array_values($this->part->missing_parts ?? []),
                    ],
                    PartAutomatedHold::TrackerNoCertifiedParents => [
                        'linkText' => 'View parents',
                        'url' => '#part-dependencies',
                    ],
                    PartWarning::WarningBasePartMismatch => $this->detailLines($messages->firstWhere('check', $item['check'])->text),
                    default => $item['check']->isMultiLine()
                        ? ['linkText' => 'View details', 'lines' => $item['lines'], 'moreLines' => $item['moreLines']]
                        : [],
                },
            ))
            ->values()
            ->all();
    }

    /** @return array{linkText?: string, lines?: list<string>} */
    private function detailLines(?string $text): array
    {
        return blank($text) ? [] : ['linkText' => 'View details', 'lines' => explode("\n", $text)];
    }

    /**
     * @param list<string> $lines
     * @param iterable<Part> $parts
     * @return Issue
     */
    private function issue(
        string $key,
        string $label,
        string $text,
        LibraryIcon $icon = LibraryIcon::Issue,
        bool $isWarning = false,
        bool $isDismissable = false,
        ?string $linkText = null,
        ?string $url = null,
        array $lines = [],
        int $moreLines = 0,
        iterable $parts = [],
    ): array {
        return compact('key', 'label', 'text', 'icon', 'isWarning', 'isDismissable', 'linkText', 'url', 'lines', 'moreLines', 'parts');
    }

    private function counted(string $noun, int $count): string
    {
        return "{$count} " . Str::plural($noun, $count);
    }
}
