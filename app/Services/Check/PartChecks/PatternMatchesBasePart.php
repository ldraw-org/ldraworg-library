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
use App\Services\LDraw\SurfaceFace;
use Illuminate\Support\Str;

/**
 * Warns when a patterned part's surface differs from that of the part without the pattern. Nothing is
 * reported when the two cannot be compared.
 */
class PatternMatchesBasePart extends BaseCheck
{
    use PartOnly;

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
            text: $this->locate($difference),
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

        $areas = array_filter([
            'missing' => $difference->missingArea,
            'extra' => $difference->extraArea,
        ]);

        return collect($areas)
            ->map(fn (float $area, string $kind): string => max(0.1, round($area, 1)) . " square LDU {$kind}")
            ->implode(', ');
    }

    /**
     * Where to look for the difference, one line for what is missing and one for what is extra.
     */
    private function locate(SurfaceDifference $difference): string
    {
        return collect([
            'Largest area only the base part has' => $difference->missingFace,
            'Largest area only this part has' => $difference->extraFace,
        ])
            ->filter()
            ->map(fn (SurfaceFace $face, string $label): string => "{$label}: line {$face->line} of {$face->file}, "
                . "at {$face->toLDraw()} in this part")
            ->implode("\n");
    }
}
