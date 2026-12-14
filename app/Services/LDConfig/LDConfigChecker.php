<?php

namespace App\Services\LDConfig;

use App\Models\AltEdgeOverride;
use App\Models\Part\Part;
use App\Services\Parser\ImprovedParser;
use App\Services\Parser\ParsedPartCollection;
use Illuminate\Support\Collection;

/**
 * Whole-file checks for LDConfig.ldr that the line parser cannot make on its own.
 */
class LDConfigChecker
{
    public function __construct(
        protected ImprovedParser $parser,
    ) {
    }

    /**
     * Problems that make the file unusable: saving is refused while any remain.
     *
     * @return list<string>
     */
    public function errors(string $text): array
    {
        $lines = $this->parse($text);
        $errors = [];

        $invalid = $lines->where('invalid', true)->pluck('line_number');
        if ($invalid->isNotEmpty()) {
            $errors[] = 'Invalid lines: ' . $invalid->implode(', ');
        }

        if ($lines->name() !== 'LDConfig.ldr') {
            $errors[] = 'The Name: line must be "0 Name: LDConfig.ldr"';
        }

        if (! $lines->contains(fn (array $line): bool => preg_match(LDCfgaltGenerator::DEFINITIONS_LINE, $line['text'] ?? '') === 1)) {
            $errors[] = 'The "0 // Colour definitions" line is missing: LDCfgalt.ldr puts its notes in place of everything above it';
        }

        $colours = $this->colours($lines);
        $errors = [
            ...$errors,
            ...$this->duplicates($colours, fn (array $colour): string => (string) (int) $colour['code'], 'CODE'),
            ...$this->duplicates($colours, fn (array $colour): string => mb_strtolower($colour['name']), 'Colour name'),
            ...$this->duplicates(
                $lines->where('meta', 'avatar')->where('invalid', false),
                fn (array $avatar): string => mb_strtolower($avatar['category']),
                'Avatar category'
            ),
        ];

        $codes = $colours->map(fn (array $colour): int => (int) $colour['code'])->flip();
        foreach ($colours as $colour) {
            if (ctype_digit($colour['edge']) && ! $codes->has((int) $colour['edge'])) {
                $errors[] = "EDGE {$colour['edge']} of {$colour['name']} on line {$colour['line_number']} is not a defined colour code";
            }
        }

        return $errors;
    }

    /**
     * Likely mistakes that saving should only go past once someone has acknowledged them.
     *
     * @return list<string>
     */
    public function warnings(string $text, string $oldText): array
    {
        $lines = $this->parse($text);
        $oldLines = $this->parse($oldText);

        return [
            ...$this->updateNotChanged($lines, $oldLines),
            ...$this->missingAvatarParts($lines, $oldLines),
            ...$this->overridesMadeStale($lines, $oldLines),
        ];
    }

    /**
     * Parses line by line so line numbers match the text as edited: ImprovedParser::parse() trims the text and squeezes
     * blank lines first. Lines that parse() would blank are blanked here too, so the same lines are valid.
     */
    protected function parse(string $text): ParsedPartCollection
    {
        $text = preg_replace('~^0(?:\h+//)?\h*$~m', '', str_replace("\r\n", "\n", $text));

        return new ParsedPartCollection($this->parser->matchPerLine($text)->all());
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    protected function colours(ParsedPartCollection $lines): Collection
    {
        return $lines->where('meta', 'colour')->where('invalid', false)->values();
    }

    /**
     * @param Collection<int, array<string, mixed>> $entries
     * @param callable(array<string, mixed>): string $key
     * @return list<string>
     */
    protected function duplicates(Collection $entries, callable $key, string $label): array
    {
        return $entries
            ->groupBy($key)
            ->filter(fn (Collection $group): bool => $group->count() > 1)
            ->map(fn (Collection $group, string $value): string => "{$label} {$value} is used more than once, on lines " . $group->pluck('line_number')->implode(', '))
            ->values()
            ->all();
    }

    /**
     * @return list<string>
     */
    protected function updateNotChanged(ParsedPartCollection $lines, ParsedPartCollection $oldLines): array
    {
        $update = $lines->getFirstMeta('ldconfig_ldraworg')['update'] ?? null;
        $oldUpdate = $oldLines->getFirstMeta('ldconfig_ldraworg')['update'] ?? null;

        return $update === $oldUpdate
            ? ["LDConfig.ldr was changed but its !LDRAW_ORG Configuration UPDATE date is still {$update}"]
            : [];
    }

    /**
     * An approved LDCfgalt edge exception keeps applying when its colour changes VALUE or is removed, so the edit should say so.
     *
     * @return list<string>
     */
    protected function overridesMadeStale(ParsedPartCollection $lines, ParsedPartCollection $oldLines): array
    {
        $colours = $this->colours($lines)->keyBy(fn (array $colour): int => (int) $colour['code']);
        $oldColours = $this->colours($oldLines)->keyBy(fn (array $colour): int => (int) $colour['code']);
        $warnings = [];

        foreach (AltEdgeOverride::whereIn('code', $oldColours->keys())->orderBy('code')->get() as $override) {
            $old = $oldColours[$override->code];
            $new = $colours->get($override->code);
            if (is_null($new)) {
                $warnings[] = "{$old['name']} (CODE {$override->code}) is removed but keeps its approved LDCfgalt edge exception until that is deleted";
            } elseif (strcasecmp($new['value'], $old['value']) !== 0) {
                $warnings[] = "{$new['name']} (CODE {$override->code}) changes VALUE from {$old['value']} to {$new['value']}; its approved LDCfgalt edge {$override->edge} still applies";
            }
        }

        return $warnings;
    }

    /**
     * Only avatars that are new or point at a different part are looked up, so an existing entry does not warn on every save.
     *
     * @return list<string>
     */
    protected function missingAvatarParts(ParsedPartCollection $lines, ParsedPartCollection $oldLines): array
    {
        $oldFiles = $oldLines->where('meta', 'avatar')->where('invalid', false)->pluck('file', 'category');
        $changed = $lines->where('meta', 'avatar')
            ->where('invalid', false)
            ->filter(fn (array $avatar): bool => $oldFiles->get($avatar['category']) !== $avatar['file']);
        if ($changed->isEmpty()) {
            return [];
        }

        $found = Part::whereIn('filename', $changed->map(fn (array $avatar): string => "parts/{$avatar['file']}"))
            ->pluck('filename')
            ->flip();

        return $changed
            ->reject(fn (array $avatar): bool => $found->has("parts/{$avatar['file']}"))
            ->map(fn (array $avatar): string => "Avatar {$avatar['category']} uses {$avatar['file']}, which is not in the parts folder of the library")
            ->values()
            ->all();
    }
}
