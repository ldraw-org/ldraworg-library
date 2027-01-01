<?php

namespace App\Services\Part;

use App\Jobs\RebuildUnofficialZip;
use App\Models\Part\Part;
use App\Models\RebrickablePart;

/**
 * Re-syncs official and unofficial parts after a Rebrickable import: relinks them, updates their external
 * site keywords, marks colour combinations, updates set keywords and regenerates their headers. An official part whose keywords or
 * description change becomes a minor edit.
 */
class RelinkRebrickableParts
{
    protected const int CHUNK = 500;

    public function __construct(
        protected RebrickableSync $rebrickableSync,
    ) {
    }

    /**
     * @param array<int, int> $changedRebrickablePartIds Rebrickable parts whose external ids changed
     * @return int the number of parts re-synced
     */
    public function handle(array $changedRebrickablePartIds): int
    {
        $changed = array_flip($changedRebrickablePartIds);
        $count = 0;
        $isZipOutdated = false;

        Part::canHaveRebrickablePart()
            ->with(['rebrickable_parts', 'keywords'])
            ->lazyById(self::CHUNK)
            ->filter(fn (Part $part) => $part->canSetRebrickablePart() && $this->needsSync($part, $changed))
            ->each(function (Part $part) use (&$count, &$isZipOutdated) {
                $isZipOutdated = $this->rebrickableSync->syncRebrickablePart($part, updateOfficial: true) || $isZipOutdated;
                $count++;
            });

        if ($isZipOutdated) {
            RebuildUnofficialZip::dispatch();
        }

        return $count;
    }

    /**
     * @param array<int, int> $changed
     */
    protected function needsSync(Part $part, array $changed): bool
    {
        // Local sticker sheets are retried in case Rebrickable now lists the real sheet
        if ($part->rebrickable_parts->contains(fn (RebrickablePart $rbPart): bool => isset($changed[$rbPart->id]) || $rbPart->is_local)) {
            return true;
        }

        if ($this->rebrickableSync->needsSetKeywordUpdate($part)) {
            return true;
        }

        // Unlinked stickers are left alone, as matching one creates a local placeholder sheet
        if ($part->category->isSticker()) {
            return false;
        }

        return $this->rebrickableSync->needsColourCombinationMark($part)
            || $this->rebrickableSync->linksWouldChange($part, $this->rebrickableSync->findInDownloads($part));
    }
}
