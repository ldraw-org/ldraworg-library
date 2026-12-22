<?php

namespace App\Services\RebrickablePart;

use App\Enums\RebrickableCsvFile;
use App\Models\Part\Part;
use App\Models\Part\PartKeyword;
use App\Models\RebrickablePart;
use App\Services\External\RebrickableCsv;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Stores the first sets each print and sticker sheet appeared in, which become the set keywords of the LDraw
 * parts tied to it. They are read from the CSV downloads as the sets table holds only some of the sets.
 *
 * Sets are ordered by year, then the most pieces, so new sets never push out earlier ones. Sets count when they
 * hold the part themselves or in a minifig; packs of whole sets don't, nor do Rebrickable's Database Sets, which
 * are made up to hold parts not found in a real set.
 */
class ImportFirstSets
{
    protected const int CHUNK = 1000;

    /** How many sets are gathered for a part before the later ones are dropped, to bound the memory used */
    protected const int GATHER = 100;

    /** Rebrickable's "Database Sets" theme */
    protected const int DATABASE_SETS_THEME = 746;

    /** @var array<int, array{number: string, year: int, pieces: int}> every set, in order */
    protected array $sets = [];

    public function __construct(
        protected RebrickableCsv $rebrickableCsv,
    ) {
    }

    /**
     * @return int the number of Rebrickable parts whose first sets changed
     */
    public function handle(): int
    {
        $setsByInventory = $this->setsByInventory($this->readSets());
        $found = array_fill_keys($this->wantedParts()->pluck('number')->all(), []);

        foreach ($this->rebrickableCsv->rows(RebrickableCsvFile::InventoryParts) as $row) {
            $number = $row['part_num'];
            if (!isset($found[$number], $setsByInventory[$row['inventory_id']])) {
                continue;
            }

            array_push($found[$number], ...$setsByInventory[$row['inventory_id']]);
            if (count($found[$number]) > self::GATHER) {
                $found[$number] = $this->first($found[$number]);
            }
        }

        return $this->store($found);
    }

    /**
     * Prints and sticker sheets, tied to an LDraw part or not, so that a part submitted later has its sets at once.
     * Other Rebrickable parts are included only when a pattern is tied to them.
     *
     * @return Builder<RebrickablePart>
     */
    protected function wantedParts(): Builder
    {
        return RebrickablePart::where('is_local', false)
            ->where(fn (Builder $query): Builder => $query
                ->whereNotNull('print_of')
                ->orWhere(fn (Builder $sheets): Builder => $sheets->sticker_sheets())
                ->orWhereHas('linked_parts', fn (Builder $parts): Builder => $parts->where('is_pattern', true)));
    }

    /**
     * Fills $sets and returns each set's position in it.
     *
     * @return array<string, int>
     */
    protected function readSets(): array
    {
        $rows = [];
        foreach ($this->rebrickableCsv->rows(RebrickableCsvFile::Sets) as $row) {
            if ((int) $row['theme_id'] === self::DATABASE_SETS_THEME) {
                continue;
            }
            $rows[$row['set_num']] = [(int) $row['year'], -(int) $row['num_parts'], $row['set_num']];
        }

        $sorted = $rows;
        uasort($sorted, fn (array $a, array $b): int => $a <=> $b);

        $this->sets = [];
        $positions = [];
        foreach ($sorted as [$year, $negativePieces, $number]) {
            $base = PartKeyword::withoutSetVariant($number);
            $firstVariant = $rows["{$base}-1"] ?? null;
            // A number reused in another year is a different set, while variants of one year are a series
            $isReused = !is_null($firstVariant) && $firstVariant[0] !== $year;
            $positions[$number] = count($this->sets);
            $this->sets[] = ['number' => $isReused ? $number : $base, 'year' => $year, 'pieces' => -$negativePieces];
        }

        return $positions;
    }

    /**
     * The positions of the sets each current inventory belongs to: its own set, or every set holding the minifig.
     *
     * @param array<string, int> $positions
     * @return array<string, array<int, int>>
     */
    protected function setsByInventory(array $positions): array
    {
        $latest = $this->rebrickableCsv->latestInventories();
        $owners = array_flip($latest);
        $setsByInventory = [];

        foreach ($latest as $number => $inventory) {
            if (isset($positions[$number])) {
                $setsByInventory[$inventory] = [$positions[$number]];
            }
        }

        foreach ($this->rebrickableCsv->rows(RebrickableCsvFile::InventoryMinifigs) as $row) {
            $set = $positions[$owners[$row['inventory_id']] ?? ''] ?? null;
            $minifig = $latest[$row['fig_num']] ?? null;
            if (!is_null($set) && !is_null($minifig)) {
                $setsByInventory[$minifig][] = $set;
            }
        }

        // A minifig in many sets only ever adds its first ones
        return array_map($this->first(...), $setsByInventory);
    }

    /**
     * The first sets among the given positions, counting the variants of a set number once.
     *
     * @param array<int, int> $positions
     * @return array<int, int>
     */
    protected function first(array $positions): array
    {
        sort($positions);
        $first = [];
        foreach ($positions as $position) {
            $first[PartKeyword::withoutSetVariant($this->sets[$position]['number'])] ??= $position;
            if (count($first) === Part::MAX_SET_KEYWORDS) {
                break;
            }
        }

        return array_values($first);
    }

    /**
     * @param array<string, array<int, int>> $found
     */
    protected function store(array $found): int
    {
        $changed = 0;

        $this->wantedParts()
            ->select(['id', 'number', 'name', 'first_sets'])
            ->chunkById(self::CHUNK, function (Collection $rbParts) use ($found, &$changed): void {
                $upserts = [];
                foreach ($rbParts as $rbPart) {
                    $sets = array_map(fn (int $position): array => $this->sets[$position], $this->first($found[$rbPart->number] ?? []));
                    // Loose, as MySQL reorders the keys of stored JSON objects
                    if ($sets != ($rbPart->first_sets ?? [])) {
                        $upserts[] = ['id' => $rbPart->id, 'number' => $rbPart->number, 'name' => $rbPart->name, 'first_sets' => json_encode($sets)];
                    }
                }

                RebrickablePart::upsert($upserts, ['id'], ['first_sets']);
                $changed += count($upserts);
            });

        return $changed;
    }
}
