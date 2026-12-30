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
 * @property-read object{ldraw_colour_code: ?int, quantity: ?int, is_spare: bool, is_manual: bool} $pivot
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
     *     'first_sets': 'array',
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
            'first_sets' => 'array',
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
     * Whether the sets holding this part are those of each LDraw part tied to it. Rebrickable has only the plain
     * part for some patterns, so a plain part tied to several says nothing about any one of them.
     */
    public function hasSetsOfLinkedParts(): bool
    {
        return $this->rb_part_category_id === 58
            || !is_null($this->print_of)
            || preg_match('/(pr|pat)\d+$/', $this->number) === 1
            || count($this->ldraw ?? []) < 2;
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
                    ->withPivot('ldraw_colour_code', 'quantity', 'is_spare');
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
