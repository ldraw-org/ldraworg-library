<?php

namespace App\Models\Document;

use App\Enums\DocumentType;
use App\Models\Traits\HasUser;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An immutable snapshot of a document's content as it was saved.
 */
#[Unguarded]
class DocumentRevision extends Model
{
    use HasFactory;
    use HasUser;

    public const UPDATED_AT = null;

    /**
     * The document attributes copied into each revision.
     */
    public const SNAPSHOT_ATTRIBUTES = ['title', 'type', 'document_maintainer_id', 'revision_history', 'content'];

    /**
     * @return array{
     *     'type': 'App\\Enums\\DocumentType',
     * }
     */
    protected function casts(): array
    {
        return [
            'type' => DocumentType::class,
        ];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'document_id', 'id');
    }
}
