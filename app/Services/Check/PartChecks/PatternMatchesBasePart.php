<?php

namespace App\Services\Check\PartChecks;

use App\Enums\PartCategory;
use App\Enums\PartType;
use App\Models\Part\Part;
use App\Services\Check\BaseCheck;
use App\Services\Check\Enums\PartWarning;
use App\Services\Check\Traits\PartOnly;
use App\Services\LDraw\PartSurfaceComparer;
use App\Services\LDraw\SurfaceDifference;
use App\Services\LDraw\SurfaceFileDifference;
use Illuminate\Support\Str;

/**
 * Warns when a patterned part's surface differs from that of the part without the pattern. Nothing is
 * reported when the two cannot be compared.
 */
class PatternMatchesBasePart extends BaseCheck
{
    use PartOnly;

    /** Files listed for each of what is missing and what is extra */
    private const MAX_FILES = 10;

    public function __construct(
        protected PartSurfaceComparer $comparer,
    ) {
    }

    public function check(): iterable
    {
        $part = $this->part->rawPart();
        if (! $part->is_pattern || ! $this->isComparable($part)) {
            return;
        }

        // Not the property, which would keep the base part and its body with the part for as long as a job holds it
        $base = $part->base_part()->first();
        if ($part->isUnofficial()) {
            $base = $base?->unofficial_part ?? $base;
        }
        if ($base === null || ! $this->isComparable($base) || ! $this->isUnpatternedVersion($base, $part)) {
            return;
        }

        $difference = $this->comparer->compare($part, $base);
        if ($difference === null || $difference->isEmpty()) {
            return;
        }

        yield $this->error(
            PartWarning::WarningBasePartMismatch,
            value: $this->describe($difference),
            type: basename($base->filename),
            text: implode("\n", [
                ...$this->locate($difference->missing, 'Only in the base part'),
                ...$this->locate($difference->extra, 'Only in this part'),
            ]),
        );
    }

    private function isComparable(Part $part): bool
    {
        return $part->type === PartType::Part
            && $part->category !== PartCategory::Moved
            && ! $part->isObsolete();
    }

    /**
     * A pattern on an assembly, e.g. 18603c02p01, has the assembly's main part 18603 as its base part.
     */
    private function isUnpatternedVersion(Part $base, Part $part): bool
    {
        $baseName = Str::chopEnd(basename($base->filename, '.dat'), '-f1');

        return Str::startsWith(basename($part->filename), "{$baseName}p");
    }

    private function describe(SurfaceDifference $difference): string
    {
        if ($difference->isMinor) {
            return 'surfaces are up to ' . config('ldraw.check.surface_minor_distance') . ' LDU apart';
        }

        return collect(['missing' => $difference->missing, 'extra' => $difference->extra])
            ->filter()
            ->map(fn (array $files, string $kind): string => $this->formatArea(array_sum(array_column($files, 'area'))) . " {$kind}")
            ->implode(', ');
    }

    /**
     * The parts and subparts to look at, one line each with the largest face that differs.
     *
     * @param list<SurfaceFileDifference> $files
     * @return list<string>
     */
    private function locate(array $files, string $label): array
    {
        $lines = array_map(
            fn (SurfaceFileDifference $file): string => "{$label}: {$this->formatArea($file->area)} in {$file->file}, "
                . "largest from line {$file->line}, placed at {$file->face()}",
            array_slice($files, 0, self::MAX_FILES)
        );
        $more = count($files) - count($lines);

        return $more > 0 ? [...$lines, "{$label}: …and {$more} more " . Str::plural('file', $more)] : $lines;
    }

    private function formatArea(float $area): string
    {
        return max(0.1, round($area, 1)) . ' square LDU';
    }
}
