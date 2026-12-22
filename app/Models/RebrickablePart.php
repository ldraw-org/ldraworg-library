<?php

namespace App\Models;

use App\Models\Omr\Set;
use App\Models\Part\Part;
use App\Models\Traits\HasParts;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * @property-read object{ldraw_colour_id: ?int, quantity: ?int, is_spare: bool, is_manual: bool} $pivot
 */
#[Unguarded]
class RebrickablePart extends Model
{
    use HasParts;

    /**
     * @return array{
     *     'bricklink': 'array',
     *     'brickowl': 'array',
     *     'brickset': 'array',
     *     'lego': 'array',
     *     'ldraw': 'array',
     *     'is_local': 'boolean',
     *     'refreshed_at': 'datetime'
     * }
     */
    protected function casts(): array
    {
        return [
            'bricklink' => 'array',
            'brickowl' => 'array',
            'brickset' => 'array',
            'lego' => 'array',
            'ldraw' => 'array',
            'is_local' => 'boolean',
            'refreshed_at' => 'datetime',
        ];
    }

    /**
     * Whether the part's colours are moulded in (dual moulded or marbled) with nothing printed on it. Rebrickable
     * ends these numbers in patNNNN; a print on such a part adds prNNNN after it.
     */
    public function isColourCombination(): bool
    {
        return !$this->is_local && preg_match('/pat\d+$/', $this->number) === 1;
    }

    /**
     * Every LDraw part tied to this part. parts() holds only those preferring it.
     */
    public function linked_parts(): BelongsToMany
    {
        return $this->belongsToMany(Part::class, 'part_rebrickable_part', 'rebrickable_part_id', 'part_id')
            ->withPivot('is_manual');
    }

    public function sets(): BelongsToMany
    {
        return $this->belongsToMany(Set::class, 'rebrickable_parts_sets', 'rebrickable_part_id', 'set_id')
                    ->withPivot('ldraw_colour_id', 'quantity', 'is_spare');
    }

    #[Scope]
    protected function sticker_sheets(Builder $query): void
    {
        $query->where('rb_part_category_id', 58);
    }

    #[Scope]
    protected function exclude_stickers(Builder $query): void
    {
        $query->where('rb_part_category_id', '!=', 58);
    }
}
