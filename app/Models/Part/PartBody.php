<?php

namespace App\Models\Part;

use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Unguarded]
class PartBody extends Model
{
    use HasFactory;

    public $timestamps = false;

    public function part(): BelongsTo
    {
        return $this->belongsTo(Part::class, 'part_id', 'id');
    }

    /**
     * An official part's body only changes when a release updates the part, i.e. while it is given a new release.
     */
    protected function body(): Attribute
    {
        return Attribute::make(
            set: function (?string $value): ?string {
                if (!$this->exists || $value === $this->getRawOriginal('body')) {
                    return $value;
                }
                $part = $this->part;
                if ($part?->isOfficial() && !$part->isDirty('part_release_id')) {
                    throw new \LogicException("The body of official part {$part->filename} can only be changed by a release");
                }

                return $value;
            }
        );
    }
}
