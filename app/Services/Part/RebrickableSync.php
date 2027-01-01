<?php

namespace App\Services\Part;

use App\Jobs\UpdateZip;
use App\Models\Part\Part;
use App\Models\Part\PartKeyword;
use App\Models\RebrickablePart;
use App\Services\RebrickablePart\StickerSheetFinder;
use App\Services\RebrickablePart\Writer as RebrickablePartWriter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Keeps a part's Rebrickable parts in step with the Rebrickable downloads and with the links admins add by
 * hand. The downloads win: a Rebrickable part they map to LDraw parts is linked only to those, so a link
 * added by hand to it is dropped, or becomes a download link when the mapping names the part. The preferred
 * Rebrickable part, used for the keywords, is chosen automatically unless an admin picked one that is
 * still linked.
 *
 * A part linked only to colour combinations is not a pattern, so it gets the Colour Combination keyword and
 * loses the "Pattern" ending its description. Other patterns and stickers get the first sets they appeared in
 * as their only set keywords, in place of any others and of CMF.
 */
class RebrickableSync
{
    public function __construct(
        protected StickerSheetFinder $stickerSheetFinder,
        protected RebrickablePartWriter $rebrickablePartWriter,
        protected GenerateHeader $generateHeader,
    ) {
    }

    /**
     * Leaves updating the unofficial zip to the caller, which may sync many parts.
     *
     * @return bool whether the part's file in the unofficial zip is now out of date
     */
    public function syncRebrickablePart(Part $part, bool $updateOfficial = false): bool
    {
        if (! $part->canSetRebrickablePart()) {
            return false;
        }

        $found = $this->findInDownloads($part);
        $this->applyLinks($part, $this->linksFromDownloads($part, $found), $this->pool($part, $found));

        $part->setExternalSiteKeywords($updateOfficial);
        if ($part->isUnofficial() || $updateOfficial) {
            $this->markColourCombination($part);
            $this->updateSetKeywords($part);
        }

        return $this->generateHeader->updatePartHeader($part) && $part->isUnofficial();
    }

    /**
     * Whether syncing would change the part's links or preferred Rebrickable part.
     *
     * @param Collection<int, RebrickablePart> $found the download matches, from findInDownloads()
     */
    public function linksWouldChange(Part $part, Collection $found): bool
    {
        $links = $this->linksFromDownloads($part, $found);

        return $links->all() != $this->currentLinks($part)->all()
            || $this->preferredId($part, $links, $this->pool($part, $found)) !== $part->rebrickable_part_id;
    }

    /**
     * Whether the part is linked only to colour combinations but its header doesn't say so yet.
     */
    public function needsColourCombinationMark(Part $part): bool
    {
        return $part->isLinkedColourCombination()
            && (!$this->hasColourCombinationKeyword($part)
                || $this->withoutPatternEnding($part->description) !== $part->description);
    }

    /**
     * Whether the set keywords differ from Rebrickable's sets. An official part is changed only when it is a minor edit
     * already, so that the sync doesn't reissue thousands of parts just for them.
     */
    public function needsSetKeywordUpdate(Part $part): bool
    {
        $keywords = $part->keywords->toBase()->pluck('keyword');

        return ($part->isUnofficial() || $part->has_minor_edit)
            && $part->withRebrickableSets($keywords)->sort()->values()->all() !== $keywords->sort()->values()->all();
    }

    /**
     * The Rebrickable parts the downloads tie to the part. A sticker's sheet may be a new local placeholder.
     *
     * @return Collection<int, RebrickablePart>
     */
    public function findInDownloads(Part $part): Collection
    {
        if ($part->category->isSticker()) {
            return collect([$this->stickerSheetFinder->findForSticker($part)])->filter()->values();
        }

        return $this->rebrickablePartWriter->findAllForPart($part);
    }

    /**
     * Sets the Rebrickable parts an admin linked by hand, and the preferred one (null to choose automatically).
     * Download links stay; picking one of them by hand does nothing. An official part whose keywords change
     * becomes a minor edit.
     *
     * @param array<int, int> $manualIds
     */
    public function setManualLinks(Part $part, array $manualIds, ?int $preferredId): void
    {
        $links = $this->currentLinks($part)->reject(fn (bool $isManual): bool => $isManual);
        // A Rebrickable part the downloads map elsewhere would be unlinked again by the next sync
        $added = RebrickablePart::where('is_local', false)
            ->where(fn (Builder $query): Builder => $query
                ->whereNull('ldraw')
                ->orWhereJsonLength('ldraw', 0)
                ->orWhereJsonContains('ldraw', basename($part->filename, '.dat')))
            ->whereIn('id', $manualIds)
            ->whereNotIn('id', $links->keys())
            ->get();
        $pool = $this->pool($part, $added);
        $links = $links->union($added->toBase()->mapWithKeys(fn (RebrickablePart $rbPart): array => [$rbPart->id => true]));

        $part->rebrickable_part_preferred_manual = !is_null($preferredId) && $links->has($preferredId);
        if ($part->rebrickable_part_preferred_manual) {
            $part->rebrickable_part_id = $preferredId;
        }
        $this->applyLinks($part, $this->withoutLocalSheets($links, $pool), $pool);

        $part->setExternalSiteKeywords(updateOfficial: true);
        $this->markColourCombination($part);
        $this->updateSetKeywords($part);
        if ($this->generateHeader->updatePartHeader($part) && $part->isUnofficial()) {
            UpdateZip::dispatch($part->withoutRelations());
        }
    }

    /**
     * An official part that changes becomes a minor edit. The mark is never taken off again, as the original
     * description can't be restored.
     */
    protected function markColourCombination(Part $part): void
    {
        if (!$this->needsColourCombinationMark($part)) {
            return;
        }

        if (!$this->hasColourCombinationKeyword($part)) {
            $part->setKeywords([...$part->keywords->pluck('keyword')->all(), PartKeyword::COLOUR_COMBINATION]);
            $part->load('keywords');
        }

        $part->description = $this->withoutPatternEnding($part->description);
        if ($part->isOfficial()) {
            $part->has_minor_edit = true;
        }
    }

    protected function updateSetKeywords(Part $part): void
    {
        if ($this->needsSetKeywordUpdate($part)) {
            $part->setKeywords($part->withRebrickableSets($part->keywords->toBase()->pluck('keyword'))->all());
            $part->load('keywords');
        }
    }

    protected function hasColourCombinationKeyword(Part $part): bool
    {
        return $part->keywords->contains(fn (PartKeyword $keyword): bool => PartKeyword::isColourCombination($keyword->keyword));
    }

    /**
     * Keeps a note in parentheses after the word, as the PatternPartDescription check allows one there.
     */
    protected function withoutPatternEnding(string $description): string
    {
        return preg_replace('~\h+Pattern(?=(?:\h+\(.*\))?$)~ui', '', $description);
    }

    /**
     * The part's links after applying the download matches, as is_manual keyed by Rebrickable part id.
     *
     * @param Collection<int, RebrickablePart> $found
     * @return Collection<int, bool>
     */
    protected function linksFromDownloads(Part $part, Collection $found): Collection
    {
        $current = $part->rebrickable_parts->toBase();
        $found = $found->toBase();
        $partNum = basename($part->filename, '.dat');

        // Links by hand stay unless the downloads map their Rebrickable part elsewhere
        $manual = $current
            ->filter(fn (RebrickablePart $rbPart): bool => $rbPart->pivot->is_manual)
            ->reject(fn (RebrickablePart $rbPart): bool => $found->contains('id', $rbPart->id)
                || (!empty($rbPart->ldraw) && !in_array($partNum, $rbPart->ldraw, true)))
            ->mapWithKeys(fn (RebrickablePart $rbPart): array => [$rbPart->id => true]);

        // A local placeholder sheet is not added beside a sheet linked by hand
        if ($found->every(fn (RebrickablePart $rbPart): bool => $rbPart->is_local) && $manual->isNotEmpty()) {
            $found = collect();
        }

        // Without a match the earlier download links stay
        $auto = $found->isEmpty()
            ? $current->reject(fn (RebrickablePart $rbPart): bool => $rbPart->pivot->is_manual)
                ->mapWithKeys(fn (RebrickablePart $rbPart): array => [$rbPart->id => false])
            : $found->mapWithKeys(fn (RebrickablePart $rbPart): array => [$rbPart->id => false]);

        return $this->withoutLocalSheets($auto->union($manual), $this->pool($part, $found));
    }

    /**
     * @param Collection<int, bool> $links
     * @param Collection<int, RebrickablePart> $pool
     */
    protected function applyLinks(Part $part, Collection $links, Collection $pool): void
    {
        if ($links->all() != $this->currentLinks($part)->all()) {
            $part->rebrickable_parts()->sync(
                $links->map(fn (bool $isManual): array => ['is_manual' => $isManual])->all()
            );
            $part->load('rebrickable_parts');
        }

        $preferredId = $this->preferredId($part, $links, $pool);
        $part->rebrickable_part_preferred_manual = $part->rebrickable_part_preferred_manual && $preferredId === $part->rebrickable_part_id;
        $part->rebrickable_part()->associate($preferredId);
        $part->save();
    }

    /**
     * The admin's pick while it is still linked, else the automatic choice.
     *
     * @param Collection<int, bool> $links
     * @param Collection<int, RebrickablePart> $pool
     */
    protected function preferredId(Part $part, Collection $links, Collection $pool): ?int
    {
        if ($part->rebrickable_part_preferred_manual && $links->has($part->rebrickable_part_id)) {
            return $part->rebrickable_part_id;
        }

        return RebrickablePartWriter::preferredOf(
            $pool->only($links->keys()->all()),
            $part,
            $links->filter()->keys()->all(),
        )?->id;
    }

    /**
     * The Rebrickable parts a part's links may name: its current ones and the given ones, keyed by id.
     *
     * @param Collection<int, RebrickablePart> $rbParts
     * @return Collection<int, RebrickablePart>
     */
    protected function pool(Part $part, Collection $rbParts): Collection
    {
        return $part->rebrickable_parts->concat($rbParts)->keyBy('id');
    }

    /**
     * @return Collection<int, bool>
     */
    protected function currentLinks(Part $part): Collection
    {
        return $part->rebrickable_parts
            ->toBase()
            ->mapWithKeys(fn (RebrickablePart $rbPart): array => [$rbPart->id => (bool) $rbPart->pivot->is_manual]);
    }

    /**
     * Drops local placeholder sheets once a real Rebrickable part is linked.
     *
     * @param Collection<int, bool> $links
     * @param Collection<int, RebrickablePart> $pool
     * @return Collection<int, bool>
     */
    protected function withoutLocalSheets(Collection $links, Collection $pool): Collection
    {
        $localIds = $pool->whereIn('id', $links->keys())->where('is_local', true)->pluck('id');

        return $localIds->count() < $links->count() ? $links->except($localIds->all()) : $links;
    }
}
