<?php

namespace App\Services\Part;

use App\Enums\ExternalSite;
use App\Enums\PartCategory;
use App\Enums\PartType;
use App\Enums\PartTypeQualifier;
use App\Events\PartHeaderEdited;
use App\Jobs\GeneratePartImage;
use App\Jobs\UpdateRebrickable;
use App\Jobs\UpdateZip;
use App\Models\Part\Part;
use App\Models\Part\PartKeyword;
use App\Models\User;
use App\Services\Parser\ParsedPartCollection;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class HeaderEdit
{
    public function __construct(
        protected GenerateHeader $generateHeader,
    ) {
    }

    public function setupHeaderData(Part $part, array $data): array
    {
        $data['help'] = implode("\n", $part->help ?? []);
        $data['keywords'] = $this->getPartKeywords($part);
        $data['history'] = self::partHistoryRows($part);
        $data['preview_rotation'] = $part->preview->value;
        return $data;
    }

    /**
     * Store the header data by applying changes
     */
    public function storeHeaderData(Part $part, array $data): Part
    {
        return DB::transaction(function () use ($part, $data): Part {
            $changes = ['old' => [], 'new' => []];

            foreach ([
                $this->updateDescription($part, $data),
                $this->updateCategory($part, $data),
                $this->updateType($part, $data),
                $this->updateTypeQualifier($part, $data),
                $this->updateHelp($part, $data),
                $this->updateKeywords($part, $data),
                $this->updateHistory($part, $data),
                $this->updateCmdline($part, $data),
                $this->updatePreview($part, $data),
            ] as $fieldChanges) {
                $changes = $this->mergeChanges($changes, $fieldChanges);
            }

            if (count($changes['new']) === 0) {
                return $part;
            }

            // The check reads the full file text, so the header has to be current first
            $this->generateHeader->updatePartHeader($part);
            $part->save();
            app(Validator::class)->checkPart($part);

            PartHeaderEdited::dispatch($part, Auth::user(), $changes, $data['editcomment'] ?? null);
            Auth::user()->notification_parts()->syncWithoutDetaching([$part->id]);

            if (Arr::has($changes['new'], 'preview')) {
                GeneratePartImage::dispatch($part->withoutRelations())->afterCommit();
            }
            if (Arr::has($changes['new'], 'keywords')) {
                UpdateRebrickable::dispatch($part->withoutRelations())->afterCommit();
            }
            UpdateZip::dispatch($part)->afterCommit();

            return $part;
        });
    }

    /**
     * Split keyword form input on commas and line breaks into a list of cleaned keywords
     *
     * @return Collection<int, string>
     */
    public static function parseKeywordInput(?string $input): Collection
    {
        return collect(preg_split('/[,\r\n]+/', $input ?? ''))
            ->map(fn (string $keyword): string => Str::squish($keyword))
            ->filter()
            ->values();
    }

    /**
     * The keywords typed in the edit form plus the ones the Rebrickable sync manages, which the form leaves out
     *
     * @param  Collection<int, string>  $keywords
     * @return Collection<int, string>
     */
    public static function withManagedKeywords(Part $part, Collection $keywords): Collection
    {
        $managed = $part->keywords
            ->toBase()
            ->pluck('keyword')
            ->filter(fn (string $kw): bool => self::isManagedKeyword($part, $kw));

        return $keywords
            ->reject(fn (string $kw): bool => self::isManagedKeyword($part, $kw))
            ->merge($managed)
            ->when($part->isLinkedColourCombination(), fn (Collection $kws): Collection => $kws->push(PartKeyword::COLOUR_COMBINATION))
            ->unique()
            ->pipe(fn (Collection $kws): Collection => $part->withRebrickableSets($kws));
    }

    /**
     * Build the !HISTORY lines for the history rows of the edit form
     *
     * @param  iterable<array{created_at?: mixed, user_id?: mixed, comment?: ?string}>  $rows
     * @return Collection<int, string>
     */
    public static function historyLines(iterable $rows): Collection
    {
        return collect($rows)
            ->map(
                fn (array $row): string =>
                '0 !HISTORY ' .
                (new Carbon(Arr::get($row, 'created_at')))->toDateString() .
                ' ' .
                (User::find(Arr::get($row, 'user_id'))?->historyString() ?? '') .
                ' ' .
                Str::squish(Arr::get($row, 'comment') ?? '')
            )
            ->values();
    }

    /**
     * The part's current !HISTORY lines, oldest first, formatted the same way as the edit form's rows
     * so that stored whitespace differences are not seen as an edit
     *
     * @return Collection<int, string>
     */
    public static function partHistoryLines(Part $part): Collection
    {
        return self::historyLines(self::partHistoryRows($part));
    }

    // ---------------------------
    // Helper methods

    /**
     * Merge a field's changes into the running list of changes
     */
    private function mergeChanges(array $currentChanges, array $newChanges): array
    {
        $currentChanges['old'] = array_merge($currentChanges['old'], $newChanges['old']);
        $currentChanges['new'] = array_merge($currentChanges['new'], $newChanges['new']);
        return $currentChanges;
    }

    /**
     * Get the part's keywords as a sorted list, without those managed by the Rebrickable sync
     */
    private function getPartKeywords(Part $part): string
    {
        return $part->keywords
            ->reject(fn (PartKeyword $kw): bool => self::isManagedKeyword($part, $kw->keyword))
            ->sortBy('keyword')
            ->implode('keyword', ', ');
    }

    private static function isManagedKeyword(Part $part, string $keyword): bool
    {
        return (!is_null($part->rebrickable_part) && ExternalSite::isSiteKeyword($keyword))
            || (PartKeyword::isColourCombination($keyword) && $part->isLinkedColourCombination())
            || (PartKeyword::isSetOrCmf($keyword) && $part->rebrickableSetKeywords()->isNotEmpty());
    }

    /**
     * Get the part's history as edit form rows, oldest first
     *
     * @return array<int, array{created_at: mixed, user_id: int, comment: ?string}>
     */
    private static function partHistoryRows(Part $part): array
    {
        return $part->history->sortBy('created_at')->map->only('created_at', 'user_id', 'comment')->all();
    }

    /**
     * Update description
     */
    private function updateDescription(Part $part, array $data): array
    {
        $changes = ['old' => [], 'new' => []];

        if ($data['description'] !== $part->description) {
            $changes['old']['description'] = $part->description;
            $changes['new']['description'] = $data['description'];
            $part->description = $data['description'];
        }

        return $changes;
    }

    /**
     * Update category from the dropdown
     */
    private function updateCategory(Part $part, array $data): array
    {
        $changes = ['old' => [], 'new' => []];

        if (!$part->type->inPartsFolder()) {
            return $changes;
        }

        $cat = PartCategory::tryFrom($data['category'] ?? '');
        if (!is_null($cat) && $cat !== $part->category) {
            $changes['old']['category'] = $part->category?->value;
            $changes['new']['category'] = $cat->value;
            $part->category = $cat;
        }

        return $changes;
    }

    /**
     * Update type based on user input
     */
    private function updateType(Part $part, array $data): array
    {
        $changes = ['old' => [], 'new' => []];

        if ($part->type->inPartsFolder() && Arr::has($data, 'type')) {
            $pt = PartType::tryFrom($data['type']);
            if ($pt && $pt !== $part->type) {
                $changes['old']['type'] = $part->type->value;
                $changes['new']['type'] = $pt->value;
                $part->type = $pt;
            }
        }

        return $changes;
    }

    /**
     * Update type qualifier
     */
    private function updateTypeQualifier(Part $part, array $data): array
    {
        $changes = ['old' => [], 'new' => []];

        $pq = Arr::has($data, 'type_qualifier')
            ? PartTypeQualifier::tryFrom($data['type_qualifier'])
            : null;

        if ($part->type_qualifier !== $pq) {
            $changes['old']['qual'] = $part->type_qualifier?->value ?? '';
            $changes['new']['qual'] = $pq?->value ?? '';
            $part->type_qualifier = $pq;
        }

        return $changes;
    }

    /**
     * Update help text, ignoring changes that are only leading or trailing whitespace
     */
    private function updateHelp(Part $part, array $data): array
    {
        $changes = ['old' => [], 'new' => []];

        $oldHelp = $part->help ?? [];

        $newHelp = [];
        if (filled($data['help'] ?? null)) {
            $normalized = preg_replace("/\r\n|\r/", "\n", $data['help']);
            $prefixed = "0 !HELP " . str_replace("\n", "\n0 !HELP ", $normalized);
            $newHelp = (new ParsedPartCollection($prefixed))->help() ?? [];
        }

        if (implode("\n", array_map('trim', $oldHelp)) !== implode("\n", array_map('trim', $newHelp))) {
            $changes['old']['help'] = $oldHelp ? "0 !HELP " . implode("\n0 !HELP ", $oldHelp) : '';
            $changes['new']['help'] = $newHelp ? "0 !HELP " . implode("\n0 !HELP ", $newHelp) : '';
            $part->help = $newHelp === [] ? null : $newHelp;
        }

        return $changes;
    }

    /**
     * Update keywords based on user input
     */
    private function updateKeywords(Part $part, array $data): array
    {
        $changes = ['old' => [], 'new' => []];

        $new_kws = self::withManagedKeywords($part, self::parseKeywordInput($data['keywords'] ?? null));

        $partKeywords = collect($part->keywords->pluck('keyword')->all());
        if ($partKeywords->diff($new_kws)->isNotEmpty() || $new_kws->diff($partKeywords)->isNotEmpty()) {
            $changes['old']['keywords'] = implode(", ", $partKeywords->all());
            $changes['new']['keywords'] = implode(", ", $new_kws->all());
            $part->setKeywords($new_kws->all());
        }

        return $changes;
    }

    /**
     * Update history section
     */
    private function updateHistory(Part $part, array $data): array
    {
        $changes = ['old' => [], 'new' => []];

        $old_hist = self::partHistoryLines($part);
        $new_hist = self::historyLines($data['history'] ?? []);

        if ($new_hist->diff($old_hist)->isNotEmpty() || $old_hist->diff($new_hist)->isNotEmpty()) {
            $changes['old']['history'] = $old_hist->implode("\n");
            $part->setHistory((new ParsedPartCollection($new_hist->implode("\n")))->history() ?? []);
            $part->load('history');
            $changes['new']['history'] = self::partHistoryLines($part)->implode("\n");
        }

        return $changes;
    }

    /**
     * Update cmdline section
     */
    private function updateCmdline(Part $part, array $data): array
    {
        $changes = ['old' => [], 'new' => []];

        $newCmd = trim(Arr::get($data, 'cmdline') ?? '');
        $newCmd = $newCmd === '' ? null : $newCmd;
        if ($part->cmdline !== $newCmd) {
            $changes['old']['cmdline'] = $part->cmdline ?? '';
            $changes['new']['cmdline'] = $newCmd ?? '';
            $part->cmdline = $newCmd;
        }

        return $changes;
    }

    /**
     * Update preview section
     */
    private function updatePreview(Part $part, array $data): array
    {
        $changes = ['old' => [], 'new' => []];

        $preview = $data['preview_rotation'];

        if ($part->preview !== $preview) {
            $changes['old']['preview'] = $part->preview->ldrawString();
            $changes['new']['preview'] = $preview->ldrawString();
            $part->preview = $preview;
        }

        return $changes;
    }
}
