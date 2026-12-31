<?php

namespace App\Services\Part\Release;

use App\Events\PartReleased;
use App\Models\Part\Part;
use App\Models\Part\PartEvent;
use App\Models\Part\PartRelease;
use App\Models\RebrickablePart;
use App\Models\User;
use App\Services\Part\BasePartSync;
use App\Services\Part\GenerateHeader;
use Closure;

class PartReleaser
{
    /**
     * Parts per query: each part keeps its body (16.5KB on average, up to 2.6MB for a texmap), history and
     * keywords loaded until its chunk is done.
     */
    protected const int CHUNK = 100;

    public function __construct(
        protected AddViewImage $addViewImage,
        protected GenerateHeader $generateHeader,
        protected BasePartSync $basePartSync,
    ) {
    }

    /**
     * Make every unofficial part marked for release official.
     * Iterates by id because fixes are deleted as they are released.
     *
     * @param ?Closure(int): void $onProgress called with the running count after each part
     * @return list<int> the ids of the official parts updated by a released fix
     */
    public function releaseMarkedParts(PartRelease $release, User $actor, string $stagingFolder, ?Closure $onProgress = null): array
    {
        $released = 0;
        $fixedIds = [];
        Part::unofficial()
            ->where('marked_for_release', true)
            ->lazyById(self::CHUNK)
            ->each(function (Part $part) use ($release, $actor, $stagingFolder, $onProgress, &$released, &$fixedIds): void {
                $fixedId = $this->releasePart($part, $release, $actor, $stagingFolder);
                if (!is_null($fixedId)) {
                    $fixedIds[] = $fixedId;
                }
                if (!is_null($onProgress)) {
                    $onProgress(++$released);
                }
            });

        return $fixedIds;
    }

    /**
     * Fold official parts with pending header-only edits into the release.
     * Must run before releaseMarkedParts(): a part whose fix is in this update
     * is excluded only while that fix still exists.
     * Iterates by id because each part drops out of the query once released.
     */
    public function releaseMinorEdits(PartRelease $release, User $actor): void
    {
        Part::releasableMinorEdits()
            ->lazyById(self::CHUNK)
            ->each(function (Part $part) use ($release, $actor): void {
                $this->addHistoryLine($part, $actor, 'Minor header edits');
                $this->addHistoryLine($part, $actor, "Official Update {$release->name}");
                $part->part_release_id = $release->id;
                $part->has_minor_edit = false;
                $this->generateHeader->updatePartHeader($part);
                $part->save();
            });
    }

    /**
     * Refresh the external site keywords of every part about to be released,
     * so the regenerated release headers carry them.
     */
    public function updateExternalSiteKeywords(): void
    {
        Part::canHaveRebrickablePart()
            ->where(
                fn ($query) => $query
                    ->where(fn ($marked) => $marked->unofficial()->where('marked_for_release', true))
                    ->orWhere(fn ($minorEdit) => $minorEdit->releasableMinorEdits())
            )
            ->lazyById(self::CHUNK)
            ->each(fn (Part $part) => $part->setExternalSiteKeywords(true));
    }

    /**
     * @return ?int the id of the official part a fix updated, null for a new part
     */
    protected function releasePart(Part $part, PartRelease $release, User $actor, string $stagingFolder): ?int
    {
        $this->addHistoryLine($part, $actor, "Official Update {$release->name}");

        PartEvent::unofficial()->where('part_id', $part->id)->update(['part_release_id' => $release->id]);

        PartReleased::dispatch($part->id, $actor->id, $release->id, $release->name);

        if ($part->isFix()) {
            return $this->releaseFix($part, $release);
        }

        $this->releaseNewPart($part, $release, $stagingFolder);

        return null;
    }

    /**
     * Gives the official part the fix's Rebrickable links plus its own links added by hand. A preferred part
     * picked by hand on the fix, then on the official part, wins over the fix's automatic one.
     */
    protected function mergeRebrickableLinks(Part $fix, Part $officialPart): void
    {
        $links = $officialPart->rebrickable_parts
            ->filter(fn (RebrickablePart $rbPart): bool => $rbPart->pivot->is_manual)
            ->concat($fix->rebrickable_parts)
            ->mapWithKeys(fn (RebrickablePart $rbPart): array => [$rbPart->id => ['is_manual' => (bool) $rbPart->pivot->is_manual]]);
        $officialPart->rebrickable_parts()->sync($links->all());
        $officialPart->load('rebrickable_parts');

        if ($fix->rebrickable_part_preferred_manual || !$officialPart->rebrickable_part_preferred_manual) {
            $officialPart->rebrickable_part_id = $fix->rebrickable_part_id ?? $officialPart->rebrickable_part_id;
            $officialPart->rebrickable_part_preferred_manual = $fix->rebrickable_part_preferred_manual;
        }
        $officialPart->unsetRelation('rebrickable_part');
    }

    /**
     * @return int the id of the updated official part
     */
    protected function releaseFix(Part $part, PartRelease $release): int
    {
        $officialPart = $part->official_part;
        $officialPart->fill([
            'description' => $part->description,
            'user_id' => $part->user_id,
            'type' => $part->type,
            'type_qualifier' => $part->type_qualifier,
            'part_release_id' => $release->id,
            'license' => $part->license,
            'bfc' => $part->bfc,
            'category' => $part->category,
            'cmdline' => $part->cmdline,
            'help' => $part->help,
            'header' => $part->header,
            'preview' => $part->preview,
        ]);
        $this->mergeRebrickableLinks($part, $officialPart);
        // Before anything saves the part: an official body only changes while its new release is unsaved
        $officialPart->setBody($part->body);
        $officialPart->setSubparts($part->subparts);
        $officialPart->setKeywords($part->keywords->pluck('keyword')->values()->all());
        $officialPart->setHistory($part->history);
        $this->basePartSync->syncBasePart($officialPart);
        $this->generateHeader->updatePartHeader($officialPart);
        $officialPart->save();

        // The recheck after the release replaces these, keeping the warnings dismissed on the fix dismissed
        $officialPart->check_messages()->delete();
        $part->check_messages()->update(['part_id' => $officialPart->id]);

        PartEvent::where('part_release_id', $release->id)
            ->where('part_id', $part->id)
            ->update(['part_id' => $officialPart->id]);

        $part->deleteAllMedia();
        $part->deleteQuietly();

        return $officialPart->id;
    }

    protected function releaseNewPart(Part $part, PartRelease $release, string $stagingFolder): void
    {
        if ($part->type->inPartsFolder()) {
            $this->addViewImage->handle($part, $release, $stagingFolder);
        }
        $part->part_release_id = $release->id;
        $part->clearMediaCollection('image');
        $this->generateHeader->updatePartHeader($part);
        $part->save();
    }

    protected function addHistoryLine(Part $part, User $actor, string $comment): void
    {
        $part->history()->create([
            'user_id' => $actor->id,
            'comment' => $comment,
        ]);
    }
}
