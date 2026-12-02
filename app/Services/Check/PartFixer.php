<?php

namespace App\Services\Check;

use App\Services\Check\Contracts\LineFixer;
use App\Services\Check\Enums\PartError;
use App\Services\Check\PartChecks\NoIdenticalLines;
use App\Services\Check\PartChecks\ValidLines;
use App\Services\Parser\ImprovedParser;
use App\Services\Parser\ParsedPartCollection;
use Illuminate\Support\Collection;

/**
 * Fixes the line errors that have an unambiguous repair. An error is fixable when its PartError is
 * registered here and the registered fixer accepts the reported line.
 */
class PartFixer
{
    /** A fix can expose another fixable error on the same line, e.g. an uncrossed bowtie that is not coplanar */
    private const MAX_PASSES = 3;

    private const TEXMAP_GEOMETRY_PREFIX = '0 !: ';

    /** @var array<string, class-string<LineFixer>> PartError value => fixer, in the order fixes apply to a line */
    protected array $fixers = [
        PartError::IdenticalLines->value => Fixers\RemoveLine::class,
        PartError::DecimalPrecision->value => Fixers\FormatNumbers::class,
        PartError::TrailingZeros->value => Fixers\FormatNumbers::class,
        PartError::LeadingZeros->value => Fixers\FormatNumbers::class,
        PartError::InvalidColoredLines->value => Fixers\SetEdgeLineColour::class,
        PartError::InvalidColor24->value => Fixers\SetMainColour::class,
        PartError::IdenticalPoints->value => Fixers\QuadToTriangle::class,
        PartError::PointsColinear->value => Fixers\QuadToTriangle::class,
        PartError::QuadNotConvex->value => Fixers\RepairNonConvexQuad::class,
        PartError::QuadNotCoplanar->value => Fixers\SplitNonCoplanarQuad::class,
    ];

    public function __construct(
        protected PartChecker $checker,
    ) {
    }

    public function isFixable(CheckMessage $message): bool
    {
        $fixerClass = $this->fixerClassFor($message);

        if (is_null($fixerClass) || is_null($message->line_number) || is_null($message->text)) {
            return false;
        }

        [, $line] = $this->splitPrefix($message->text);

        return app($fixerClass)->canFix($line);
    }

    /**
     * The file with every fixable line error fixed, as parser-normalized text with DOS line endings.
     */
    public function fix(string $contents): string
    {
        $lines = explode("\n", ImprovedParser::normalize($contents));

        for ($pass = 0; $pass < self::MAX_PASSES; $pass++) {
            $part = new ParsedPartCollection(implode("\n", $lines));
            $fixable = $this->checker
                ->runSingle(ValidLines::class, $part)
                ->concat($this->checker->runSingle(NoIdenticalLines::class, $part))
                ->filter(fn (CheckMessage $message): bool => $this->isFixable($message));

            if ($fixable->isEmpty()) {
                break;
            }

            /** @var Collection<int, Collection<int, CheckMessage>> $byLine */
            $byLine = $fixable->groupBy(fn (CheckMessage $message): int => $message->line_number);

            foreach ($byLine as $lineNumber => $messages) {
                $lines[$lineNumber - 1] = $this->fixLine($messages);
            }

            $lines = collect($lines)->flatten()->all();
        }

        return ImprovedParser::dosLineEndings(implode("\n", $lines)) . "\r\n";
    }

    /**
     * @param Collection<int, CheckMessage> $messages the fixable messages for one line
     * @return list<string>
     */
    protected function fixLine(Collection $messages): array
    {
        [$prefix, $line] = $this->splitPrefix($messages->first()->text);
        $reported = $messages->map(fn (CheckMessage $message): ?string => $this->fixerClassFor($message))->all();
        $lines = [$line];

        // Registry order, so numbers are formatted before the geometry fixes read them
        foreach (array_intersect(array_unique($this->fixers), $reported) as $fixerClass) {
            $fixer = app($fixerClass);
            $lines = collect($lines)
                ->flatMap(fn (string $line): array => $fixer->canFix($line) ? $fixer->fix($line) : [$line])
                ->all();
        }

        return array_map(fn (string $line): string => $prefix . $line, $lines);
    }

    /**
     * @return class-string<LineFixer>|null
     */
    protected function fixerClassFor(CheckMessage $message): ?string
    {
        return $message->check instanceof PartError ? ($this->fixers[$message->check->value] ?? null) : null;
    }

    /**
     * @return array{string, string} the texmap fallback geometry prefix (or '') and the line without it
     */
    protected function splitPrefix(string $text): array
    {
        return str_starts_with($text, self::TEXMAP_GEOMETRY_PREFIX)
            ? [self::TEXMAP_GEOMETRY_PREFIX, substr($text, strlen(self::TEXMAP_GEOMETRY_PREFIX))]
            : ['', $text];
    }
}
