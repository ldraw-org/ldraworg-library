<?php

namespace App\Services\Part;

use App\Models\Part\Part;

class ToggleManualHold
{
    public function __construct(
        protected StatusUpdater $statusUpdater,
    ) {
    }

    public function handle(Part $part): void
    {
        // Note: this does not consider the case where a part has 2 ancestor that
        // toggle differently.  The last toggle wins.
        $partIds = $part->descendantsAndSelf()->unofficial()->pluck('id')->unique();
        Part::whereKey($partIds)->update(['manual_hold_flag' => !$part->manual_hold_flag]);

        $this->statusUpdater->handle(Part::with('votes')->whereKey($partIds)->get());
    }
}
