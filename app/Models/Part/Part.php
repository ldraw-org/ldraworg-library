<?php

namespace App\Models\Part;

use App\Collections\PartCollection;
use App\Enums\EventType;
use App\Enums\ExternalSite;
use App\Enums\License;
use App\Enums\PartCategory;
use App\Enums\PartStatus;
use App\Enums\PartType;
use App\Enums\PartTypeQualifier;
use App\Enums\PreviewRotation;
use App\Enums\VoteType;
use App\Models\RebrickablePart;
use App\Models\Traits\HasCheckMessages;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use App\Models\Traits\HasPartRelease;
use App\Models\Traits\HasUser;
use App\Models\User;
use App\Models\Vote;
use App\Services\SearchNormalizer;
use Illuminate\Database\Eloquent\Attributes\CollectedBy;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Image\Enums\Fit;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Staudenmeir\LaravelAdjacencyList\Eloquent\HasGraphRelationships;
use Znck\Eloquent\Traits\BelongsToThrough as BelongsToThroughTrait;

/**
 * @method static \Staudenmeir\LaravelAdjacencyList\Eloquent\Builder<static>|Part official()
 * @method static \Staudenmeir\LaravelAdjacencyList\Eloquent\Builder<static>|Part unofficial()
 */
#[CollectedBy(PartCollection::class)]
#[Unguarded]
class Part extends Model implements HasMedia
{
    use InteractsWithMedia;
    use HasGraphRelationships;
    use BelongsToThroughTrait;
    use HasPartRelease;
    use HasUser;
    use HasFactory;
    use HasCheckMessages;

    /** The most set keywords a part gets from Rebrickable. More say little and crowd the header. */
    public const int MAX_SET_KEYWORDS = 10;

    /**
    * @return array{
    *     'type': 'App\\Enums\\PartType',
    *     'type_qualifier': 'App\\Enums\\PartTypeQualifier',
    *     'license': 'App\\Enums\\License',
    *     'part_status': 'App\\Enums\\PartStatus',
    *     'category': 'App\\Enums\\PartCategory',
    *     'delete_flag': 'boolean',
    *     'manual_hold_flag': 'boolean',
    *     'has_minor_edit': 'boolean',
    *     'missing_parts': 'array',
    *     'can_release': 'boolean',
    *     'marked_for_release': 'boolean',
    *     'is_pattern': 'boolean',
    *     'is_composite': 'boolean',
    *     'ready_for_admin': 'boolean',
    *     'rebrickable_part_preferred_manual': 'boolean',
    *     'help': 'array',
    *     'preview': 'App\\Enums\\PreviewRotation',
    *     'release_highlight': boolean,
    * }
    */
    protected function casts(): array
    {
        return [
            'type' => PartType::class,
            'type_qualifier' => PartTypeQualifier::class,
            'license' => License::class,
            'part_status' => PartStatus::class,
            'category' => PartCategory::class,
            'delete_flag' => 'boolean',
            'manual_hold_flag' => 'boolean',
            'has_minor_edit' => 'boolean',
            'missing_parts' => 'array',
            'can_release' => 'boolean',
            'marked_for_release' => 'boolean',
            'is_pattern' => 'boolean',
            'is_composite' => 'boolean',
            'ready_for_admin' => 'boolean',
            'rebrickable_part_preferred_manual' => 'boolean',
            'help' => 'array',
            'preview' => PreviewRotation::class,
            'release_highlight' => 'boolean',
        ];
    }

    public function enableCycleDetection(): bool
    {
        return true;
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('image')
            ->singleFile()
            ->useFallbackPath(public_path('images/pending.png'))
            ->useFallbackUrl(asset('images/pending.png'))
            ->useFallbackPath(public_path('images/pending-thumb.png'), 'thumb')
            ->useFallbackUrl(asset('images/pending-thumb.png'), 'thumb')
            ->registerMediaConversions(function (Media $media) {
                $this->addMediaConversion('thumb')
                    ->keepOriginalImageFormat()
                    ->fit(Fit::Contain, 35, 75);
                $this->addMediaConversion('feed-image')
                    ->keepOriginalImageFormat()
                    ->fit(Fit::Contain, 85, 85);
            });
    }

    public function newCollection(array $models = []): PartCollection
    {
        return new PartCollection($models);
    }

    public function getPivotTableName(): string
    {
        return 'related_parts';
    }

    public function getParentKeyName(): string
    {
        return 'parent_id';
    }

    public function getChildKeyName(): string
    {
        return 'subpart_id';
    }

    public function subparts(): BelongsToMany
    {
        return $this->children();
    }

    public function keywords(): BelongsToMany
    {
        return $this->belongsToMany(PartKeyword::class, 'parts_part_keywords', 'part_id', 'part_keyword_id')->orderBy('keyword');
    }

    public function notification_users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'user_part_notifications');
    }

    public function votes(): HasMany
    {
        return $this->hasMany(Vote::class, 'part_id', 'id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(PartEvent::class, 'part_id', 'id');
    }

    public function history(): HasMany
    {
        return $this->hasMany(PartHistory::class, 'part_id', 'id')->oldest();
    }

    public function body(): HasOne
    {
        return $this->hasOne(PartBody::class, 'part_id', 'id');
    }

    public function unofficial_part(): BelongsTo
    {
        return $this->BelongsTo(Part::class, 'unofficial_part_id', 'id');
    }

    public function official_part(): HasOne
    {
        return $this->HasOne(Part::class, 'unofficial_part_id', 'id');
    }

    public function base_part(): BelongsTo
    {
        return $this->BelongsTo(Part::class, 'base_part_id', 'id');
    }

    public function suffix_parts(): HasMany
    {
        return $this->HasMany(Part::class, 'base_part_id', 'id');
    }

    public function patterns(): HasMany
    {
        return $this->HasMany(Part::class, 'base_part_id', 'id')->where('is_pattern', true);
    }

    public function composites(): HasMany
    {
        return $this->HasMany(Part::class, 'base_part_id', 'id')->where('is_composite', true);
    }

    public function shortcuts(): HasMany
    {
        return $this->HasMany(Part::class, 'base_part_id', 'id')->where('category', PartCategory::StickerShortcut);
    }

    public function unknown_part_number(): BelongsTo
    {
        return $this->BelongsTo(UnknownPartNumber::class, 'unknown_part_number_id', 'id');

    }

    /**
     * The preferred Rebrickable part, used for the external site keywords.
     */
    public function rebrickable_part(): BelongsTo
    {
        return $this->belongsTo(RebrickablePart::class, 'rebrickable_part_id', 'id');
    }

    /**
     * Every Rebrickable part the part is tied to, from the Rebrickable downloads or, with is_manual, by hand.
     */
    public function rebrickable_parts(): BelongsToMany
    {
        return $this->belongsToMany(RebrickablePart::class, 'part_rebrickable_part', 'part_id', 'rebrickable_part_id')
            ->withPivot('is_manual');
    }

    #[Scope]
    protected function byName(Builder $query, string $name): void
    {
        $name = str_replace('\\', '/', $name);
        if (pathinfo($name, PATHINFO_EXTENSION) == "png") {
            $name = "textures/{$name}";
        }

        $query->where(function ($q) use ($name) {
            $q->orWhere('filename', "p/{$name}")->orWhere('filename', "parts/{$name}");
        });
    }

    /**
     * The parts used, directly or through other parts, by a part with one of the statuses.
     *
     * Walks down once from the parts with the statuses. Checking the ancestors of each part
     * (e.g. whereHas('ancestors')) runs a recursive query for every row.
     *
     * @param array<PartStatus> $statuses
     */
    #[Scope]
    protected function hasAncestorWithStatus(Builder $query, array $statuses): void
    {
        // Not $this: the graph relations point their model's table at the recursive expression
        $part = new self();
        $pivotTable = $part->getPivotTableName();

        $subparts = DB::table($pivotTable)
            ->join($part->getTable(), $part->getQualifiedKeyName(), '=', $part->getQualifiedParentKeyName())
            ->select($part->getQualifiedChildKeyName())
            ->whereIn($part->qualifyColumn('part_status'), $statuses);
        $nestedSubparts = DB::table($pivotTable)
            ->join('used_parts', 'used_parts.id', '=', $part->getQualifiedParentKeyName())
            ->select($part->getQualifiedChildKeyName());

        $query->whereIn(
            $query->getModel()->getQualifiedKeyName(),
            DB::table('used_parts')
                ->select('id')
                ->withRecursiveExpression('used_parts', $subparts->union($nestedSubparts), ['id'])
        );
    }

    /**
     * The ids of the parts that use, directly or through other parts, one of the given parts, for whereIn() or whereNotIn().
     *
     * Walks up once from the given parts. Checking the descendants of each part (e.g. whereHas('descendants')) runs a
     * recursive query for every row.
     *
     * @param Builder<Part> $parts
     * @param bool $includeSelf whether to include the given parts themselves
     */
    public static function idsUsing(Builder $parts, bool $includeSelf = false): QueryBuilder
    {
        // Not $parts' model: the graph relations point their model's table at the recursive expression
        $part = new self();
        $pivotTable = $part->getPivotTableName();
        $partIds = $parts->toBase()->select($part->getQualifiedKeyName());

        $users = $includeSelf
            ? $partIds
            : DB::table($pivotTable)
                ->select($part->getQualifiedParentKeyName())
                ->whereIn($part->getQualifiedChildKeyName(), $partIds);
        $indirectUsers = DB::table($pivotTable)
            ->join('using_parts', 'using_parts.id', '=', $part->getQualifiedChildKeyName())
            ->select($part->getQualifiedParentKeyName());

        return DB::table('using_parts')
            ->select('id')
            ->withRecursiveExpression('using_parts', $users->union($indirectUsers), ['id']);
    }

    /**
     * The ids of the parts that one of the given parts uses, directly or through other parts, for whereIn().
     *
     * @param Builder<Part> $parts
     */
    public static function idsUsedBy(Builder $parts): QueryBuilder
    {
        // Not $parts' model: the graph relations point their model's table at the recursive expression
        $part = new self();
        $pivotTable = $part->getPivotTableName();

        $subparts = DB::table($pivotTable)
            ->select($part->getQualifiedChildKeyName())
            ->whereIn($part->getQualifiedParentKeyName(), $parts->toBase()->select($part->getQualifiedKeyName()));
        $nestedSubparts = DB::table($pivotTable)
            ->join('used_parts', 'used_parts.id', '=', $part->getQualifiedParentKeyName())
            ->select($part->getQualifiedChildKeyName());

        return DB::table('used_parts')
            ->select('id')
            ->withRecursiveExpression('used_parts', $subparts->union($nestedSubparts), ['id']);
    }

    /**
     * The patterned parts whose base part is, or uses, one of the given parts but that do not use one themselves.
     * Their geometry is compared to the base part's, so they need a recheck when one of the given parts changes.
     *
     * @param array<int> $partIds
     */
    #[Scope]
    protected function patternsOfPartsUsing(Builder $query, array $partIds): void
    {
        $query->where('is_pattern', true)
            ->whereIn('base_part_id', self::idsUsing(self::whereKey($partIds), true))
            ->whereNotIn('id', self::idsUsing(self::whereKey($partIds), true));
    }

    /**
     * The parts that list the file in missing_parts because they reference it but it did not exist.
     */
    #[Scope]
    protected function waitingOn(Builder $query, string $filename): void
    {
        $query->whereJsonContains('missing_parts', self::missingName($filename));
    }

    /**
     * The name missing_parts uses for a file, e.g. "s/3001s01.dat" for "parts/s/3001s01.dat".
     */
    public static function missingName(string $filename): string
    {
        return preg_replace('#^(p/|parts/)#', '', $filename);
    }

    #[Scope]
    protected function searchHeader(Builder $query, string $search): void
    {
        if ($search !== '') {
            //Pull the terms out of the search string
            $pattern = '#([^\s"]+)|"([^"]*)"#u';
            preg_match_all($pattern, $search, $matches, PREG_SET_ORDER);

            foreach ($matches as $m) {
                $char = '\\';
                $term = str_replace(
                    [$char, '%', '_'],
                    [$char.$char, $char.'%', $char.'_'],
                    $m[count($m) - 1]
                );
                $query->whereLike('header', "%{$term}%");
            }
        }
    }

    #[Scope]
    protected function searchFull(Builder $query, string $search): void
    {
        $query->whereRaw(
            "MATCH({$query->qualifyColumn('search_text')}) AGAINST (? IN BOOLEAN MODE)",
            [SearchNormalizer::booleanMode($search)]
        );
    }

    /**
     * Orders the parts by how well they match a search, best first:
     * the file name, then a file name starting with the search (3001 before 30018), then any file name starting with it,
     * then the description equal to the search, then starting with it, then containing every required word,
     * then the shortest description, the shortest file name, the fulltext score and the file name.
     */
    #[Scope]
    protected function orderBySearchRelevance(Builder $query, string $search): void
    {
        $baseName = "SUBSTRING_INDEX({$query->qualifyColumn('filename')}, '/', -1)";
        // The description as the index holds it, see setSearchText()
        $description = "SUBSTRING_INDEX(SUBSTRING_INDEX({$query->qualifyColumn('search_text')}, ' | ', 4), ' | ', -1)";

        $name = SearchNormalizer::fileName($search);
        if (!is_null($name)) {
            $query->orderByRaw("{$baseName} IN (?, ?) DESC", [$name, "{$name}.dat"])
                ->orderByRaw(
                    "({$baseName} LIKE ? AND SUBSTRING({$baseName}, ?, 1) NOT REGEXP '[0-9]') DESC",
                    [self::escapeLike($name) . '%', mb_strlen($name) + 1]
                )
                ->orderByRaw("{$baseName} LIKE ? DESC", [self::escapeLike($name) . '%']);
        }

        $required = SearchNormalizer::requiredText($search);
        if ($required !== []) {
            $text = implode(' ', $required);
            $containsAll = implode(' AND ', array_fill(0, count($required), "{$description} LIKE ?"));
            $query->orderByRaw("{$description} = ? DESC", [$text])
                ->orderByRaw("{$description} LIKE ? DESC", [self::escapeLike($text) . '%'])
                ->orderByRaw(
                    "({$containsAll}) DESC",
                    array_map(fn (string $word): string => '%' . self::escapeLike($word) . '%', $required)
                );
        }

        $query->orderByRaw("CHAR_LENGTH({$query->qualifyColumn('description')})")
            ->orderByRaw("CHAR_LENGTH({$query->qualifyColumn('filename')})");

        $normalized = SearchNormalizer::booleanMode($search);
        if ($normalized !== '') {
            $query->orderByRaw(
                "MATCH({$query->qualifyColumn('search_text')}) AGAINST (? IN BOOLEAN MODE) DESC",
                [$normalized]
            );
        }

        $query->orderBy($query->qualifyColumn('filename'));
    }

    protected static function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }

    #[Scope]
    protected function orderByStatus(Builder $query, string $direction = 'asc'): void
    {
        $statuses = array_column(PartStatus::cases(), 'value');
        $query->orderByRaw(
            'FIELD(part_status, ' . implode(', ', array_fill(0, count($statuses), '?')) . ') ' . ($direction === 'desc' ? 'desc' : 'asc'),
            $statuses
        );
    }

    #[Scope]
    protected function partsFolderOnly(Builder $query): void
    {
        $query->whereIn('type', PartType::partsFolderTypes());
    }

    #[Scope]
    protected function canHaveRebrickablePart(Builder $query): void
    {
        $query->partsFolderOnly()
            ->activeParts()
            ->where(
                fn (Builder $query2) =>
                $query2->orWhereNull('type_qualifier')->orWhere('type_qualifier', PartTypeQualifier::Alias)
            )
            ->whereNotLike('description', '~%')
            ->whereNotLike('description', '|%');
    }

    /**
     * Official parts with pending header-only edits that are not being superseded by a fix.
     */
    #[Scope]
    protected function releasableMinorEdits(Builder $query): void
    {
        $query->official()
            ->where('has_minor_edit', true)
            ->whereDoesntHave('unofficial_part');
    }

    #[Scope]
    protected function activeParts(Builder $query): void
    {
        $query->whereNotIn('category', [PartCategory::Obsolete, PartCategory::Moved]);
    }

    /**
     * Official filenames are permanent: models in the wild reference them.
     * A new official name only arises from a "~Moved to" part plus a new unofficial part.
     */
    protected function filename(): Attribute
    {
        return Attribute::make(
            set: function (string $value): string {
                $wasOfficial = $this->exists
                    && ($this->isOfficial() || $this->getRawOriginal('part_release_id') !== null);
                if ($wasOfficial && $value !== $this->getRawOriginal('filename')) {
                    throw new \LogicException("The filename of official part {$this->getRawOriginal('filename')} cannot be changed");
                }

                return $value;
            }
        );
    }

    protected function metaName(): Attribute
    {
        return Attribute::make(
            get: fn () => Str::of($this->filename)
                ->replaceMatches('/^(parts\/|p\/)/i', '')
                ->replace('/', '\\')
                ->toString()
        );
    }

    public function uncertified_subparts(): Collection
    {
        return $this
            ->descendants()
            ->whereIn('part_status', [PartStatus::AwaitingAdminReview, PartStatus::Needs2MoreVotes, PartStatus::Needs1MoreVote, PartStatus::ErrorsFound])
            ->get()
            ->unique();
    }

    public function attributionEditors(): Collection
    {
        return User::whereKeyNot($this->user_id)
            ->whereAll(['is_ptadmin', 'is_synthetic'], false)
            ->whereHas(
                'part_history',
                fn ($q) => $q->where('part_id', $this->id)
            )
            ->get();
    }

    public function isText(): bool
    {
        return $this->type->isDatFormat();
    }

    public function isTexmap(): bool
    {
        return $this->type->isImageFormat();
    }

    public function isUnofficial(): bool
    {
        return is_null($this->part_release_id);
    }

    public function isOfficial(): bool
    {
        return !$this->isUnofficial();
    }

    public function isObsolete(): bool
    {
        return $this->category == PartCategory::Obsolete ||
            Str::of($this->description)->contains('(Obsolete)') ||
            Str::of($this->description)->startsWith('~Obsolete');
    }

    public function isFix(): bool
    {
        return $this->isUnofficial() && !is_null($this->official_part);
    }

    public function isNotFix(): bool
    {
        return is_null($this->official_part);
    }

    public function hasFix(): bool
    {
        return $this->isOfficial() && !is_null($this->unofficial_part);
    }

    public function doesntHaveFix(): bool
    {
        return is_null($this->unofficial_part);
    }

    public function canSetRebrickablePart(): bool
    {
        return $this->type->inPartsFolder() &&
            !$this->isObsolete() &&
            $this->category != PartCategory::Moved &&
            $this->type_qualifier !== PartTypeQualifier::FlexibleSection &&
            $this->type_qualifier !== PartTypeQualifier::PhysicalColour &&
            !Str::of($this->description)->startsWith('~') &&
            !Str::of($this->description)->startsWith('|');
    }

    public function getExternalSiteNumber(ExternalSite $external): ?string
    {
        $rbPart = $this->rebrickable_part;

        if (!is_null($rbPart) && $rbPart->is_local) {
            return null;
        }

        if (is_null($rbPart)) {
            $match = $this->keywords->first(function (PartKeyword $kw) use ($external) {
                return Str::of($kw->keyword)->lower()
                    ->startsWith(strtolower($external->value) . ' ');
            });

            if (!$match) {
                return null;
            }

            $num = trim(Str::after(
                strtolower($match->keyword),
                strtolower($external->value . ' ')
            ));

            return $num === '' ? null : $num;
        }
        if ($external === ExternalSite::Rebrickable) {
            return $rbPart->number;
        }

        $name = $rbPart->ldraw_number ?? basename($this->filename, '.dat');
        $siteList = ($rbPart->{$external->value}) ?? [];
        $number = collect($siteList)->first(function (string $siteNumber) use ($name) {
            return $siteNumber === $name;
        });
        return $number ?: Arr::first($siteList);
    }

    public function lastChange(): Carbon
    {
        if ($this->isOfficial()) {
            $recent_change = $this->release->created_at;
        } else {
            $most_recent_event = $this->events()
                ->unofficial()
                ->whereIn(
                    'event_type',
                    [EventType::Submit, EventType::Rename, EventType::HeaderEdit, EventType::Release]
                )
                ->latest()
                ->first();
            $recent_change = $most_recent_event?->created_at ?? $this->created_at;
        }
        // Zip files only save in 2 sec, even increments
        // This ensures consistancy in time reporting
        if ($recent_change->format('U') % 2 == 1) {
            return $recent_change->subSecond();
        }
        return $recent_change;
    }

    public function libFolder(): string
    {
        return $this->isUnofficial() ? 'unofficial' : 'official';
    }


    public function orderedEvents(): Collection
    {
        return $this->events->sortBy([
            ['created_at', 'asc'],
            fn (PartEvent $a, PartEvent $b) => ($a->event_type == EventType::Submit ? 0 : 1) <=> ($b->event_type == EventType::Submit ? 0 : 1)
        ]);
    }

    public function get(bool $dos = true, bool $dataFile = false): string
    {
        if ($this->isTexmap()) {
            if ($dataFile === true) {
                $data = str_split($this->body->body, 80);
                $file = "0 !DATA " . str_replace(['parts/textures/', 'p/textures/'], '', $this->filename) . "\n";
                $file .= "0 !: " . implode("\n0 !: ", $data) . "\n";
                if ($dos === true) {
                    $file = preg_replace('#\R#us', "\r\n", $file);
                }
            } else {
                $file = base64_decode($this->body->body);
            }
        } else {
            $file = rtrim($this->header) . "\n\n" . ($this->body->body ?? '');
            if ($dos === true) {
                $file = preg_replace('#\R#us', "\r\n", $file);
            }
        }
        return $file;
    }

    protected function voteTypeCount(): array
    {

        return array_merge(
            [VoteType::AdminReview->value => 0, VoteType::Certify->value => 0, VoteType::Hold->value => 0, VoteType::AdminFastTrack->value => 0],
            $this->votes->countBy('vote_type')->all()
        );
    }

    public function updatePartStatus(): void
    {
        if ($this->isOfficial()) {
            $this->part_status = PartStatus::Official;
            $this->saveQuietly();
            return;
        }
        $old_sort = $this->part_status;
        $data = $this->voteTypeCount();
        $certifications = $data[VoteType::Certify->value] + $data[VoteType::AdminReview->value];

        $this->part_status = match (true) {
            $data[VoteType::Hold->value] > 0 || $this->manual_hold_flag || $this->hasStoredErrors() => PartStatus::ErrorsFound,
            $data[VoteType::AdminFastTrack->value] > 0 => PartStatus::Certified,
            $certifications < 1 => PartStatus::Needs2MoreVotes,
            $certifications < 2 => PartStatus::Needs1MoreVote,
            $data[VoteType::AdminReview->value] === 0 => PartStatus::AwaitingAdminReview,
            $certifications > 2 => PartStatus::Certified,
            // An admin review and a single other certification
            default => PartStatus::Needs1MoreVote,
        };

        if ($old_sort == PartStatus::Certified && $this->part_status != PartStatus::Certified) {
            $this->marked_for_release = false;
        }
        if (
            (in_array($old_sort, [PartStatus::Certified, PartStatus::AwaitingAdminReview]) && !in_array($this->part_status, [PartStatus::Certified, PartStatus::AwaitingAdminReview])) ||
            (!in_array($old_sort, [PartStatus::Certified, PartStatus::AwaitingAdminReview]) && in_array($this->part_status, [PartStatus::Certified, PartStatus::AwaitingAdminReview]))
        ) {
            $this->updateReadyForAdmin();
        }
        $this->saveQuietly();
    }

    public function updateReadyForAdmin(): void
    {
        if ($this->isOfficial()) {
            $this->ready_for_admin = true;
            $this->saveQuietly();
            return;
        }
        $old = $this->ready_for_admin;
        $this->ready_for_admin =
            in_array($this->part_status, [PartStatus::Certified, PartStatus::AwaitingAdminReview]) &&
            !$this->descendants()->whereIn('part_status', [PartStatus::Needs1MoreVote, PartStatus::Needs2MoreVotes, PartStatus::ErrorsFound])->exists();
        if ($old != $this->ready_for_admin) {
            $this->saveQuietly();
            $this->ancestors->unique()->unofficial()->each(function (Part $p) {
                $p->ready_for_admin =
                    in_array($p->part_status, [PartStatus::Certified, PartStatus::AwaitingAdminReview]) &&
                    !$p->descendants()->whereIn('part_status', [PartStatus::Needs1MoreVote, PartStatus::Needs2MoreVotes, PartStatus::ErrorsFound])->exists();
                $p->saveQuietly();
            });
        }
    }

    /**
     * Whether every Rebrickable part tied to this one has moulded in colours and no print. The Rebrickable sync
     * then manages the Colour Combination keyword.
     */
    public function isLinkedColourCombination(): bool
    {
        return $this->rebrickable_parts->isNotEmpty()
            && $this->rebrickable_parts->every(fn (RebrickablePart $rbPart): bool => $rbPart->isColourCombination());
    }

    /**
     * Keywords for the first sets Rebrickable lists a pattern or sticker in, earliest first. Empty for other parts
     * and for shortcuts and colour combinations, which aren't tied to particular sets. When there are any, the
     * part's set keywords are managed: these replace whatever others it has.
     *
     * @return SupportCollection<int, string>
     */
    public function rebrickableSetKeywords(): SupportCollection
    {
        $isSticker = $this->category?->isSticker() ?? false;
        $isPrinted = $this->is_pattern && $this->type !== PartType::Shortcut;
        if ((!$isSticker && !$isPrinted) ||
            !$this->canSetRebrickablePart() ||
            $this->isLinkedColourCombination() ||
            $this->keywords->contains(fn (PartKeyword $kw): bool => PartKeyword::isColourCombination($kw->keyword))
        ) {
            return collect();
        }

        return $this->rebrickable_parts
            ->toBase()
            ->filter(fn (RebrickablePart $rbPart): bool => $rbPart->hasSetsOfLinkedParts())
            ->flatMap(fn (RebrickablePart $rbPart): array => $rbPart->first_sets ?? [])
            ->sortBy([['year', 'asc'], ['pieces', 'desc'], ['number', 'asc']])
            ->unique(fn (array $set): string => PartKeyword::withoutSetVariant($set['number']))
            ->take(self::MAX_SET_KEYWORDS)
            ->map(fn (array $set): string => "Set {$set['number']}")
            ->values();
    }

    /**
     * The keywords with their set and CMF keywords replaced by the sets from Rebrickable. Unchanged when Rebrickable
     * lists no sets for the part.
     *
     * @param SupportCollection<int, string> $keywords
     * @return SupportCollection<int, string>
     */
    public function withRebrickableSets(SupportCollection $keywords): SupportCollection
    {
        $sets = $this->rebrickableSetKeywords();
        if ($sets->isEmpty()) {
            return $keywords;
        }

        // Keywords are stored once whatever their case, so a set already there keeps its spelling
        $spelling = $keywords->keyBy(fn (string $kw): string => strtolower($kw));

        return $keywords
            ->reject(fn (string $kw): bool => PartKeyword::isSetOrCmf($kw))
            ->concat($sets->map(fn (string $kw): string => $spelling->get(strtolower($kw), $kw)))
            ->values();
    }

    public function setKeywords(array|Collection $keywords): void
    {
        $keywords = collect($keywords);

        $keywordIds = $keywords
            ->filter()
            ->map(fn (string $kw) => Str::of($kw)->trim()->squish()->toString())
            ->filter()
            ->map(function (string $kw): int {
                $stored = Str::of($kw)->ucfirst()->toString();

                return PartKeyword::firstOrCreate(
                    ['keyword' => $stored],
                )->id;
            })
            ->unique()
            ->values();
        $this->keywords()->sync($keywordIds->all());
    }

    public function setExternalSiteKeywords(bool $updateOfficial = false): void
    {
        $rbPart = $this->rebrickable_part;
        if (is_null($rbPart) ||
            $rbPart->is_local ||
            ($this->isOfficial() && !$updateOfficial) ||
            $this->category->isInactive() ||
            ($rbPart->rb_part_category_id == 58 && $this->category == PartCategory::StickerShortcut)
        ) {
            return;
        }

        $partNum = basename($this->filename, '.dat');
        $before = $this->keywords->pluck('keyword')->sort()->values()->all();

        $idsToRemove = $this->keywords
            ->filter(fn (PartKeyword $kw) => ExternalSite::isSiteKeyword($kw->keyword))
            ->pluck('id');

        if ($idsToRemove->isNotEmpty()) {
            $this->keywords()->detach($idsToRemove->all());
            $this->load('keywords');
        }

        $keywords = $this->keywords->pluck('keyword')->all();

        if ($rbPart->number !== $partNum) {
            $keywords[] = ucfirst(ExternalSite::Rebrickable->value) . ' ' . $rbPart->number;
        }

        foreach (ExternalSite::cases() as $site) {
            if ($site === ExternalSite::Rebrickable) {
                continue;
            }

            $num = $this->getExternalSiteNumber($site);
            if (!is_null($num) && $num !== $partNum) {
                $keywords[] = ucfirst($site->value) . ' ' . $num;
            }
        }

        $this->setKeywords($keywords);
        $this->load('keywords');

        // An official part's header only needs reissuing when its keywords actually changed
        if ($this->isOfficial() && $this->keywords->pluck('keyword')->sort()->values()->all() !== $before) {
            $this->has_minor_edit = true;
        }
    }

    public function setHistory(array|SupportCollection $history): void
    {
        $this->history()->delete();

        $history = collect($history);

        if ($history->first() instanceof PartHistory) {
            $history = $history->map(fn (PartHistory $h): array => [
                'username' => $h->user->name,
                'realname' => $h->user->realname,
                'date'     => $h->created_at,
                'comment'  => $h->comment,
            ]);
        }

        $history->each(function (array $hist): void {
            $userId = $hist['username']
                ? User::where('name', $hist['username'])->firstOrFail()->id
                : User::where('realname', $hist['realname'])->firstOrFail()->id;

            $this->history()->create([
                'user_id'    => $userId,
                'created_at' => $hist['date'],
                'comment'    => $hist['comment'],
            ]);
        });
    }

    public function setSubparts(array|Collection $subparts): void
    {
        $currentPartId   = $this->id;
        $currentFilename = $this->filename;

        if ($subparts instanceof Collection) {
            $partIds = $subparts
                ->pluck('id')
                ->filter(fn ($id) => $id !== $currentPartId)
                ->all();

            $this->subparts()->sync($partIds);
            $this->missing_parts = [];
            $this->save();
            return;
        }
        $subparts = collect($subparts)
            ->filter(fn ($filename) => $filename && $filename !== $currentFilename)
            ->values();
        if ($subparts->isEmpty()) {
            $this->subparts()->sync([]);
            $this->missing_parts = [];
            $this->save();
            return;
        }

        $foundParts = Part::whereIn('filename', $subparts)->get();
        $partIds = [];
        $missing = [];

        $missingMap = [];
        foreach ($subparts as $filename) {
            $logicalName = self::missingName($filename);
            $missingMap[$logicalName][] = $filename;
        }

        foreach ($missingMap as $logicalName => $paths) {
            $found = false;
            foreach ($paths as $path) {
                if ($foundParts->where('filename', $path)->isNotEmpty()) {
                    $found = true;
                    break;
                }
            }

            if (!$found) {
                $missing[] = $logicalName;
            }
        }

        $this->subparts()->sync($foundParts->pluck('id'));
        $this->missing_parts = $missing;
        $this->save();
    }

    public function setBody(string|PartBody $body): void
    {
        $body = $body instanceof PartBody ? $body->body : $body;
        if (is_null($this->body)) {
            $this->body()->create([
                'body' => $body
            ]);
            $this->load('body');
            return;
        }
        // The body's guard needs this instance, which a release has given its new release
        $this->body->setRelation('part', $this);
        $this->body->body = $body;
        $this->body->save();
    }

    public function setBodyQuietly(string|PartBody $body): void
    {
        $body = $body instanceof PartBody ? $body->body : $body;
        if (is_null($this->body)) {
            $partBody = $this->body()->make(['body' => $body]);
            $partBody->saveQuietly();
            $this->load('body');
            return;
        }
        $this->body->setRelation('part', $this);
        $this->body->body = $body;
        $this->body->saveQuietly();
    }
    public function setSearchText(): void
    {
        $file = str_replace('-', 'd', $this->filename);
        $filename = basename($file);
        $baseName = basename($file, '.dat');
        $description = SearchNormalizer::indexText($this->description);

        $keywords = $this->keywords->pluck('keyword')->map(fn ($k) => SearchNormalizer::indexText($k))->implode(' | ');
        $hist = $this->history->pluck('comment')->map(fn ($c) => SearchNormalizer::indexText($c))->implode(' | ');
        $help = collect($this->help ?? [])->map(fn ($h) => SearchNormalizer::indexText($h))->implode(' | ');

        // The description is always the fourth entry, orderBySearchRelevance() reads it from there
        $search_text = [
            $baseName,
            $baseName,
            $filename,
            $description,
            ...array_filter([$keywords, $hist, $help]),
        ];

        $finalString = implode(" | ", $search_text);
        $this->search_text = str_replace(['"', "'"], '', $finalString);
        $this->saveQuietly();
    }

    public function statusCode(): string
    {
        if ($this->isUnofficial()) {
            $code = '(';
            $codes = $this->voteTypeCount();
            foreach ([VoteType::AdminFastTrack->value, VoteType::AdminReview->value, VoteType::Certify->value, VoteType::Hold->value] as $letter) {
                $code .= str_repeat($letter, $codes[$letter]);
            }
            return $code .= is_null($this->official_part) ? 'N)' : 'F)';
        } else {
            return $this->part_status->label();
        }
    }
}
