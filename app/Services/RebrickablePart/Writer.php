<?php

namespace App\Services\RebrickablePart;

use App\Enums\RebrickableCsvFile;
use App\Models\Part\Part;
use App\Models\RebrickablePart;
use App\Services\External\RebrickableCsv;
use Illuminate\Contracts\Filesystem\FileNotFoundException;
use Illuminate\Support\Collection;

class Writer
{
    public function __construct(
        protected RebrickableCsv $rebrickableCsv,
    ) {
    }

    /**
     * Ids of the given Rebrickable parts keyed by number: stored ones first, then any others created from
     * parts.csv. Created parts have no external ids yet; the next full import adds them. Numbers in neither
     * are left out.
     *
     * @param array<int, string> $numbers
     * @return array<string, int>
     */
    public function idsFromDatabaseOrCsv(array $numbers): array
    {
        $ids = RebrickablePart::whereIn('number', $numbers)->pluck('id', 'number')->all();
        $missing = array_flip(array_diff($numbers, array_keys($ids)));
        if ($missing === []) {
            return $ids;
        }

        try {
            $this->rebrickableCsv->rows(RebrickableCsvFile::Parts)
                ->filter(fn (array $row) => isset($missing[$row['part_num']]))
                ->each(function (array $row) use (&$ids) {
                    $ids[$row['part_num']] = RebrickablePart::firstOrCreate(
                        ['number' => $row['part_num']],
                        [
                            'name' => $row['name'],
                            'rb_part_category_id' => (int) $row['part_cat_id'],
                            'url' => "https://rebrickable.com/parts/{$row['part_num']}/",
                        ]
                    )->id;
                });
        } catch (FileNotFoundException) {
            // Without the downloads only the stored parts are known
        }

        return $ids;
    }

    /**
     * The imported Rebrickable parts the downloads tie to the part: those mapped to its LDraw number, else a
     * part with the same number.
     *
     * @return Collection<int, RebrickablePart>
     */
    public function findAllForPart(Part $part): Collection
    {
        $partNum = basename($part->filename, '.dat');

        $mapped = RebrickablePart::where('is_local', false)
            ->whereJsonContains('ldraw', $partNum)
            ->get();

        return $mapped->isNotEmpty()
            ? $mapped
            : RebrickablePart::where('is_local', false)->where('number', $partNum)->get();
    }

    /**
     * Finds the imported Rebrickable part the way the API's ldraw_id lookup does: a part mapped to the
     * LDraw number (the same number first, then the lowest), else a part with the same number.
     */
    public function findForPart(Part $part): ?RebrickablePart
    {
        return static::preferredOf($this->findAllForPart($part), $part);
    }

    /**
     * The Rebrickable part to prefer among those tied to the part: the one with the part's number, else the
     * lowest numbered from the downloads, else the lowest numbered added by hand.
     *
     * @param Collection<int, RebrickablePart> $rbParts
     * @param array<int, int> $manualIds those of $rbParts linked by hand
     */
    public static function preferredOf(Collection $rbParts, Part $part, array $manualIds = []): ?RebrickablePart
    {
        $partNum = basename($part->filename, '.dat');
        $sorted = $rbParts->sortBy('number', SORT_STRING);

        return $sorted->firstWhere('number', $partNum)
            ?? $sorted->first(fn (RebrickablePart $rbPart): bool => !in_array($rbPart->id, $manualIds, true))
            ?? $sorted->first();
    }
}
