<?php

namespace App\Services\Check\PartChecks;

use App\Enums\PartCategory;
use App\Models\Part\PartKeyword;
use App\Services\Check\BaseCheck;
use App\Services\Check\Enums\PartError;

class PatternPartDescription extends BaseCheck
{
    public function check(): iterable
    {
        if (!$this->part->type()?->inPartsFolder() || !$this->part->isPattern()) {
            return;
        }

        $notExcludedCategory = !in_array($this->part->category(), [PartCategory::Moved, PartCategory::Sticker, PartCategory::StickerShortcut]);
        $hasPattern = preg_match('~Pattern(?:\h+\(.*\))?$~ui', $this->part->description(), $matches);
        $doesntHavekeyword = collect($this->part->keywords())
            ->doesntContain(fn (string $keyword) => PartKeyword::isColourCombination($keyword));
        if ($notExcludedCategory && !$hasPattern && $doesntHavekeyword) {
            yield $this->error(PartError::PatternNotInDescription);
        }
    }
}
