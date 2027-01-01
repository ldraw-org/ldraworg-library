<?php

namespace App\Services\Support;

use App\Enums\PartCategory;
use App\Enums\PartTypeQualifier;
use App\Models\Omr\Set;
use App\Models\Part\Part;
use App\Models\RebrickablePart;
use App\Services\Omr\Set\Writer;
use App\Services\RebrickablePart\StickerSheetStickers;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\MessageBag;

class SetPbg
{
    protected const int STICKER_SHEET_CATEGORY = 58;
    protected const int MAIN_COLOUR = 16;

    public function __construct(
        public MessageBag $messages,
        protected StickerSheetStickers $stickerSheetStickers,
        protected Writer $setWriter,
    ) {
    }

    public function pbg(string $setNumber, bool $addIfMissing = false, bool $includeSpares = true, bool $useApi = true): string|false
    {
        $set = $this->setWriter->findFromSetNumber($setNumber, $addIfMissing, $useApi);

        if ($set === null) {
            $this->messages->add('errors', $useApi ? 'Set Not Found' : 'Set Not Found. Log in to look it up at Rebrickable.');
            return false;
        }

        // Only a never synced set needs Rebrickable, and a newly created one has already had its attempt
        $partsAvailable = $set->refreshed_at !== null
            || (! $set->wasRecentlyCreated && $this->setWriter->syncParts($set, $useApi));

        if (! $partsAvailable) {
            $this->messages->add('errors', 'Unable to load the set parts from Rebrickable');
            return false;
        }

        $setParts = $set->rebrickable_parts()
            ->when(! $includeSpares, fn (Builder $query) => $query->where('rebrickable_parts_sets.is_spare', false))
            ->with('linked_parts')
            ->get();
        $items = $this->collectItems($setParts);

        return $this->makePbg($set, $this->resolveAliases($items));
    }

    /**
     * @return array<string, array<int, int>> quantities keyed by LDraw filename, then colour code
     */
    protected function collectItems(Collection $setParts): array
    {
        $printOfNumbers = $setParts->pluck('print_of')->filter()->unique();
        $printParents = RebrickablePart::with('linked_parts')
            ->whereIn('number', $printOfNumbers)
            ->get()
            ->keyBy('number');
        $knownFilenames = Part::whereIn(
            'filename',
            $setParts->pluck('number')
                ->concat($printOfNumbers)
                ->concat($setParts->pluck('ldraw')->flatten())
                ->concat($printParents->pluck('ldraw')->flatten())
                ->filter()
                ->unique()
                ->map(fn (string $number) => $this->buildFilename($number))
        )->pluck('filename')->flip();

        $items = [];
        foreach ($setParts as $part) {
            $filenames = $this->partFilenames($part, $printParents, $knownFilenames);

            if ($filenames->isEmpty()) {
                $this->addMissingPartMessage($part);
                continue;
            }

            $colour = $this->resolveColour($part);
            foreach ($filenames as $filename) {
                $items[$filename][$colour] = ($items[$filename][$colour] ?? 0) + $part->pivot->quantity;
            }
        }

        return $items;
    }

    /**
     * @return Collection<int, string>
     */
    protected function partFilenames(RebrickablePart $part, Collection $printParents, Collection $knownFilenames): Collection
    {
        if ($this->isStickerSheet($part)) {
            $stickers = $this->stickerSheetStickers->completeSet($part)->pluck('filename')->values();
            if ($stickers->isNotEmpty()) {
                return $stickers;
            }
        }

        $filename = $this->bestFilename($part->number, $part->linked_parts, $part->ldraw ?? [], $knownFilenames);

        if ($filename === null && $part->print_of !== null) {
            $printParent = $printParents->get($part->print_of);
            $filename = $this->bestFilename(
                $part->print_of,
                $printParent->linked_parts ?? collect(),
                $printParent->ldraw ?? [],
                $knownFilenames
            );

            if ($filename !== null) {
                $this->messages->add(
                    'unpatterned',
                    $this->rebrickablePartLink($part) . ' as ' . e($this->basename($filename))
                );
            }
        }

        return collect($filename === null ? [] : [$filename]);
    }

    /**
     * A Rebrickable part can be linked to several LDraw parts, so prefer the one sharing its number.
     *
     * Linked parts include those linked by hand. A part the sync has not linked yet falls back to the
     * LDraw parts its mapping names before one with the same number.
     *
     * @param array<int, string> $mappedNumbers the LDraw numbers Rebrickable maps the part to
     */
    protected function bestFilename(string $number, Collection $linkedParts, array $mappedNumbers, Collection $knownFilenames): ?string
    {
        $exact = $this->buildFilename($number);
        $linked = $linkedParts->pluck('filename')->sort();

        if ($linked->contains($exact)) {
            return $exact;
        }

        $mapped = collect($mappedNumbers)
            ->map(fn (string $number) => $this->buildFilename($number))
            ->filter(fn (string $filename) => $knownFilenames->has($filename))
            ->sort();

        return $linked->first() ?? $mapped->first() ?? ($knownFilenames->has($exact) ? $exact : null);
    }

    /**
     * @param array<string, array<int, int>> $items
     * @return array<string, array<int, int>>
     */
    protected function resolveAliases(array $items): array
    {
        $aliases = Part::whereIn('filename', array_keys($items))
            ->whereNull('unofficial_part_id')
            ->where(
                fn (Builder $query) => $query
                    ->where('category', PartCategory::Moved)
                    ->orWhere('type_qualifier', PartTypeQualifier::Alias)
            )
            ->with('subparts')
            ->get()
            ->keyBy('filename');

        $resolved = [];
        foreach ($items as $filename => $colours) {
            $target = $aliases->get($filename)?->subparts->value('filename') ?? $filename;
            foreach ($colours as $colour => $quantity) {
                $resolved[$target][$colour] = ($resolved[$target][$colour] ?? 0) + $quantity;
            }
        }

        return $resolved;
    }

    protected function resolveColour(RebrickablePart $part): int
    {
        $colour = $part->pivot->ldraw_colour_code;

        if ($colour !== null) {
            return $colour;
        }

        // Sticker sheets have no colour of their own on Rebrickable
        if (! $this->isStickerSheet($part)) {
            $this->messages->add(
                'errors',
                'LDraw color not found for part ' . e($part->number) . ', using ' . self::MAIN_COLOUR
            );
        }

        return self::MAIN_COLOUR;
    }

    /**
     * @param array<string, array<int, int>> $items
     */
    protected function makePbg(Set $set, array $items): string
    {
        $lines = [
            '[options]',
            'kind=basic',
            "caption=Set {$set->number} - {$set->name}",
            "description=Parts in set {$set->number} - {$set->name}",
            'sortDesc=false',
            'sortOn=description',
            'sortCaseInSens=true',
            '<items>',
        ];

        foreach ($items as $filename => $colours) {
            foreach ($colours as $colour => $quantity) {
                $lines[] = "{$this->basename($filename)}.dat: [color={$colour}][count={$quantity}]";
            }
        }

        return implode("\n", $lines);
    }

    protected function addMissingPartMessage(RebrickablePart $part): void
    {
        $this->messages->add('missing', $this->rebrickablePartLink($part));
    }

    /**
     * An escaped HTML link to the part on Rebrickable labelled with its number and name
     */
    protected function rebrickablePartLink(RebrickablePart $part): string
    {
        $url = e($part->url ?? "https://rebrickable.com/parts/{$part->number}/");
        $label = e("{$part->number} ({$part->name})");

        return "<a class=\"underline decoration-dotted hover:decoration-solid\" href=\"{$url}\">{$label}</a>";
    }

    protected function isStickerSheet(RebrickablePart $part): bool
    {
        return (int) $part->rb_part_category_id === self::STICKER_SHEET_CATEGORY;
    }

    protected function buildFilename(string $number): string
    {
        return 'parts/' . strtolower($number) . '.dat';
    }

    protected function basename(string $filename): string
    {
        return basename($filename, '.dat');
    }
}
