<?php

namespace App\Models\Document;

//use App\Enums\DocumentType;
use App\Models\Traits\HasOrder;
use App\Observers\DocumentObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use Spatie\Image\Enums\Fit;
use Spatie\Image\Image;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\TemporaryDirectory\TemporaryDirectory;

#[ObservedBy(DocumentObserver::class)]
#[Unguarded]
class Document extends Model implements HasMedia
{
    use HasOrder;
    use HasFactory;
    use InteractsWithMedia;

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
    *     'show_toc': 'boolean',
    *     'type': 'App\\Enums\\DocumentType',
    * }
    */
    protected function casts(): array
    {
        return [
            'restricted' => 'boolean',
            'published' => 'boolean',
            'draft' => 'boolean',
            'show_toc' => 'boolean',
            'type' => \App\Enums\DocumentType::class,
        ];

    }

    public function getRouteKeyName()
    {
        return 'slug';
    }

    /**
     * Documents anyone may read without signing in: published and not restricted.
     */
    #[Scope]
    protected function publiclyVisible(Builder $query): void
    {
        $query->where('published', true)->where('restricted', false);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(DocumentCategory::class, 'document_category_id', 'id');
    }

    public function maintainer(): BelongsTo
    {
        return $this->belongsTo(DocumentMaintainer::class, 'document_maintainer_id', 'id');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(DocumentRevision::class, 'document_id', 'id')->latest('id');
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('images')
            ->acceptsMimeTypes(['image/png'])
            ->registerMediaConversions(function (Media $media) {
                $this->addMediaConversion('web')
                    ->keepOriginalImageFormat()
                    ->fit(Fit::Max, 1200, 10000);
            });
    }

    /**
     * Stores an image as an optimized PNG, named after the original file with a .png extension.
     */
    public function addImage(string $path, string $originalFileName): Media
    {
        $dir = TemporaryDirectory::make()->deleteWhenDestroyed();
        $pngPath = $dir->path(Str::uuid() . '.png');
        Image::load($path)->format('png')->optimize()->save($pngPath);

        $name = pathinfo($originalFileName, PATHINFO_FILENAME);

        return $this->addMedia($pngPath)
            ->usingName($name)
            ->usingFileName($name . '.png')
            ->toMediaCollection('images');
    }

    /**
     * URLs of the document's images keyed by file name, as Markdown refers to them.
     *
     * @return array<string, string>
     */
    public function imageUrls(): array
    {
        return $this->getMedia('images')
            ->mapWithKeys(fn (Media $media): array => [$media->file_name => $media->getAvailableUrl(['web'])])
            ->all();
    }

    /**
     * Deletes images that a later upload with the same file name replaced.
     */
    public function removeReplacedImages(): void
    {
        $this->media()
            ->where('collection_name', 'images')
            ->orderByDesc('id')
            ->get()
            ->groupBy('file_name')
            ->each(fn ($sameName) => $sameName->skip(1)->each->delete());
        $this->unsetRelation('media');
    }
}
