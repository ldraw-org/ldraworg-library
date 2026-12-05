<?php

namespace App\Models\Document;

//use App\Enums\DocumentType;
use App\Models\Traits\HasOrder;
use App\Observers\DocumentObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[ObservedBy(DocumentObserver::class)]
#[Unguarded]
class Document extends Model
{
    use HasOrder;
    use HasFactory;

    protected $with = [
        'category'
    ];

    /**
     * Note stored with the revision recorded when this document is next saved; not a column.
     */
    public ?string $revisionNote = null;

    /**
    * @return array{
    *     'restricted': 'boolean',
    *     'published': 'boolean',
    *     'draft': 'boolean',
    *     'type': 'App\\Enums\\DocumentType',
    * }
    */
    protected function casts(): array
    {
        return [
            'restricted' => 'boolean',
            'published' => 'boolean',
            'draft' => 'boolean',
            'type' => \App\Enums\DocumentType::class,
        ];

    }

    public function getRouteKeyName()
    {
        return 'slug';
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(DocumentCategory::class, 'document_category_id', 'id');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(DocumentRevision::class, 'document_id', 'id')->latest('id');
    }

}
