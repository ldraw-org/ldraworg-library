<?php

namespace App\Models\Document;

use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A person or group responsible for documents. The Unmaintained entry marks documents nobody formally curates.
 */
#[Unguarded]
class DocumentMaintainer extends Model
{
    use HasFactory;

    public const UNMAINTAINED = 'Unmaintained';

    public $timestamps = false;

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class, 'document_maintainer_id', 'id');
    }

    public function isUnmaintained(): bool
    {
        return $this->name === self::UNMAINTAINED;
    }
}
