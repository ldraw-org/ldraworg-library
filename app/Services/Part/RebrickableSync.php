<?php

namespace App\Services\Part;

use App\Models\Part\Part;
use App\Models\RebrickablePart;
use App\Services\RebrickablePart\StickerSheetFinder;
use App\Services\RebrickablePart\Writer as RebrickablePartWriter;

class RebrickableSync
{
    public function __construct(
        protected StickerSheetFinder $stickerSheetFinder,
        protected RebrickablePartWriter $rebrickablePartWriter,
        protected GenerateHeader $generateHeader,
    ) {
    }

    public function syncRebrickablePart(Part $part, bool $updateOfficial = false): void
    {
        if (! $part->canSetRebrickablePart()) {
            return;
        }

        if ($part->category->isSticker()) {
            $rbPart = $this->stickerSheetFinder->findForSticker($part);
            // A local placeholder sheet never replaces a sheet set by hand
            if (!$part->rebrickable_part_manual || ($rbPart && !$rbPart->is_local)) {
                $part->rebrickable_part()->associate($rbPart);
                $part->rebrickable_part_manual = false;
                $part->save();
            }
        } else {
            $this->rebrickablePartWriter->linkPart($part);
        }

        $part->setExternalSiteKeywords($updateOfficial);
        $this->generateHeader->updatePartHeader($part);
    }

    /**
     * Links the part to a Rebrickable part chosen by an admin. The link is flagged as manual and lasts until
     * the Rebrickable data matches the part. An official part whose keywords change becomes a minor edit.
     */
    public function linkManually(Part $part, RebrickablePart $rbPart): void
    {
        $part->rebrickable_part()->associate($rbPart);
        $part->rebrickable_part_manual = true;
        $part->save();

        $part->setExternalSiteKeywords(updateOfficial: true);
        $this->generateHeader->updatePartHeader($part);
    }

}
