<?php

namespace App\Models\Part;

use App\Observers\PartKeywordObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Unguarded]
#[ObservedBy(PartKeywordObserver::class)]

class PartKeyword extends Model
{
    /** Marks a part with moulded in colours, whose name has a pattern suffix but which has nothing printed on it */
    public const string COLOUR_COMBINATION = 'Colour Combination';

    public $timestamps = false;

    public function parts(): BelongsToMany
    {
        return $this->belongsToMany(Part::class, 'parts_part_keywords', 'part_keyword_id', 'part_id');
    }

    /**
     * Whether the keyword says which set a part is from, by number like "Set 6075" or as a collectible minifigure
     * like "CMF Series 4".
     */
    public static function isSetOrCmf(string $keyword): bool
    {
        return preg_match('/^(set\s|cmf)/i', $keyword) === 1;
    }

    public static function withoutSetVariant(string $number): string
    {
        return preg_replace('/-\d+$/', '', $number);
    }

    public static function isColourCombination(string $keyword): bool
    {
        return strcasecmp($keyword, self::COLOUR_COMBINATION) === 0;
    }
}
