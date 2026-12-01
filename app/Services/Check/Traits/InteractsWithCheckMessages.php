<?php

namespace App\Services\Check\Traits;

use App\Services\Check\Contracts\CheckItem;
use App\Services\Check\Enums\CheckType;
use Illuminate\Support\Collection;

trait InteractsWithCheckMessages
{
    /** Lines listed for each multi-line check; a part can have thousands */
    public const MAX_LINES_PER_CHECK = 50;

    public function getErrors(): self
    {
        return $this->getCheckType(CheckType::Error);
    }

    public function getWarnings(): self
    {
        return $this->getCheckType(CheckType::Warning);
    }

    public function getTrackerHolds(): self
    {
        return $this->getCheckType(CheckType::TrackerHold);
    }

    protected function getCheckType(CheckType $checkType): self
    {
        return $this->filter(fn ($message) => $message->check->type() == $checkType);
    }

    public function hasErrors(): bool
    {
        return $this->hasCheckType(CheckType::Error);
    }

    public function hasWarnings(): bool
    {
        return $this->hasCheckType(CheckType::Warning);
    }

    public function hasTrackerHolds(): bool
    {
        return $this->hasCheckType(CheckType::TrackerHold);
    }

    public function doesntHaveErrors(): bool
    {
        return !$this->hasErrors();
    }

    public function doesntHaveWarnings(): bool
    {
        return !$this->hasWarnings();
    }

    public function doesntHaveTrackerHolds(): bool
    {
        return !$this->hasTrackerHolds();
    }

    public function hasIssues(): bool
    {
        return $this->hasErrors() || $this->hasWarnings() || $this->hasTrackerHolds();
    }

    public function doesntHaveIssues(): bool
    {
        return !$this->hasIssues();
    }

    public function hasHoldableIssues(): bool
    {
        return $this->hasErrors() || $this->hasTrackerHolds();
    }

    public function doesntHaveHoldableIssues(): bool
    {
        return !$this->hasHoldableIssues();
    }

    protected function hasCheckType(CheckType $checkType): bool
    {
        return $this->contains(fn ($message) => $message->check->type() == $checkType);
    }

    /**
     * Messages grouped for display. A multi-line check lists at most MAX_LINES_PER_CHECK lines and counts
     * the rest in moreLines.
     */
    public function messageArray(): Collection
    {
        return $this
            ->groupBy(fn ($m) => $m->check->value)
            ->map(fn ($messages) => [
                'check' => $check = $messages->first()->check,
                'message' => $messages->first()->message(),
                'lines' => $check->isMultiLine()
                    ? $messages->take(self::MAX_LINES_PER_CHECK)->map(fn ($m) => "Line {$m->line_number}: {$m->text}")->values()->all()
                    : null,
                'moreLines' => $check->isMultiLine()
                    ? max(0, $messages->count() - self::MAX_LINES_PER_CHECK) + $this->omittedLineCount($check)
                    : 0,
            ])
            ->groupBy(fn (array $m) => $m['check']->type()->value)
            ->map(fn ($messages) => [
                'type' => $messages->first()['check']->type(),
                'checks' => $messages,
            ]);
    }

    /**
     * Messages of the check dropped before this collection was built.
     */
    protected function omittedLineCount(CheckItem $check): int
    {
        return 0;
    }

    public function tableArray(): Collection
    {
        return $this
            ->map(
                fn ($message) =>
                $message->check->isMultiLine()
                    ? $message->check->multiLineHeader()
                    : $message->message(),
            )
            ->unique();
    }

}
