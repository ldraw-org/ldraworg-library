<?php

namespace App\Services\Check;

use App\Services\Check\Contracts\CheckItem;
use App\Services\Check\Traits\InteractsWithCheckMessages;
use Illuminate\Support\Collection;
use Livewire\Wireable;

/**
 * Wireable so the counts capped() leaves behind survive Livewire requests.
 *
 * @extends Collection<int, CheckMessage>
 */
class CheckMessageCollection extends Collection implements Wireable
{
    use InteractsWithCheckMessages;

    /** @var array<string, int> messages dropped by capped(), keyed by check value */
    protected array $omittedLines = [];

    public static function fromArray(array $messages): self
    {
        return static::make(
            collect($messages)
                ->filter()
                ->map(
                    fn ($message) =>
                $message instanceof CheckMessage
                    ? $message
                    : CheckMessage::fromArray($message)
                )
                ->values()
        );
    }

    /**
     * The first MAX_LINES_PER_CHECK messages of each check, in order, with the rest counted, so a file with
     * thousands of line errors stays small in Livewire state.
     */
    public function capped(): static
    {
        $seen = [];
        $capped = $this
            ->filter(function (CheckMessage $message) use (&$seen): bool {
                $seen[$message->check->value] = ($seen[$message->check->value] ?? 0) + 1;

                return $seen[$message->check->value] <= self::MAX_LINES_PER_CHECK;
            })
            ->values();

        $capped->omittedLines = $this->omittedLines;

        foreach ($seen as $check => $count) {
            if ($count > self::MAX_LINES_PER_CHECK) {
                $capped->omittedLines[$check] = ($capped->omittedLines[$check] ?? 0) + $count - self::MAX_LINES_PER_CHECK;
            }
        }

        return $capped;
    }

    /**
     * The messages without the given check, keeping the other checks' omitted counts.
     */
    public function withoutCheck(CheckItem $check): static
    {
        $remaining = $this->reject(fn (CheckMessage $message): bool => $message->check === $check)->values();
        $remaining->omittedLines = array_diff_key($this->omittedLines, [$check->value => true]);

        return $remaining;
    }

    protected function omittedLineCount(CheckItem $check): int
    {
        return $this->omittedLines[$check->value] ?? 0;
    }

    /**
     * @return array{messages: list<CheckMessage>, omittedLines: array<string, int>}
     */
    public function toLivewire(): array
    {
        return ['messages' => $this->values()->all(), 'omittedLines' => $this->omittedLines];
    }

    /**
     * @param array{messages: list<CheckMessage>, omittedLines?: array<string, int>} $value
     */
    public static function fromLivewire($value): static
    {
        $collection = static::make($value['messages']);
        $collection->omittedLines = $value['omittedLines'] ?? [];

        return $collection;
    }
}
