<?php

namespace App\Services\Part;

use App\Enums\PartStatus;
use App\Jobs\CheckPart;
use App\Models\Part\Part;
use Illuminate\Support\Collection;

class StatusUpdater
{
    /**
     * Updates the status of the parts. The automated holds of the parts using, or used by, a part depend on whether
     * it is certified, so those are queued for a recheck when that changes.
     *
     * @param Collection<int, Part> $parts
     */
    public function handle(Collection $parts): void
    {
        $changed = $parts->filter(function (Part $part): bool {
            $wasCertified = $part->part_status === PartStatus::Certified;
            $part->updatePartStatus();

            return $wasCertified !== ($part->part_status === PartStatus::Certified);
        });

        if ($changed->isEmpty()) {
            return;
        }

        $relatedIds = Part::idsUsing(Part::whereKey($changed->pluck('id')))
            ->pluck('id')
            ->merge($changed->flatMap(fn (Part $part): Collection => $part->descendants()->pluck('id')))
            ->unique();
        $related = Part::unofficial()->whereKey($relatedIds)->get();

        if ($related->isNotEmpty()) {
            CheckPart::dispatch($related)->afterCommit();
        }
    }
}
