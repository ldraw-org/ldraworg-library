<?php

namespace App\Services\LDConfig;

use App\Services\Parser\ParsedPartCollection;
use Illuminate\Support\Collection;

/**
 * Describes, in plain words, what an edit changes in an LDConfig file: colours by CODE, avatars by category,
 * and how many other lines were added or removed.
 */
class LDConfigChanges
{
    /**
     * @return list<string>
     */
    public function describe(string $old, string $new): array
    {
        $oldLines = new ParsedPartCollection($old);
        $newLines = new ParsedPartCollection($new);

        return [
            ...$this->colourChanges($this->colours($oldLines), $this->colours($newLines)),
            ...$this->avatarChanges($this->avatars($oldLines), $this->avatars($newLines)),
            ...$this->otherChanges($oldLines, $newLines),
        ];
    }

    /**
     * @return Collection<int, array<string, mixed>> keyed by colour code
     */
    protected function colours(ParsedPartCollection $lines): Collection
    {
        return $lines->where('meta', 'colour')
            ->where('invalid', false)
            ->mapWithKeys(fn (array $colour): array => [(int) $colour['code'] => $colour]);
    }

    /**
     * @return Collection<string, array<string, mixed>> keyed by category
     */
    protected function avatars(ParsedPartCollection $lines): Collection
    {
        return $lines->where('meta', 'avatar')
            ->where('invalid', false)
            ->keyBy('category');
    }

    /**
     * @param Collection<int, array<string, mixed>> $old
     * @param Collection<int, array<string, mixed>> $new
     * @return list<string>
     */
    protected function colourChanges(Collection $old, Collection $new): array
    {
        $changes = [];
        foreach ($new as $code => $colour) {
            if (! $old->has($code)) {
                $changes[] = "Added colour {$colour['name']} (CODE {$code})";
                continue;
            }
            $differences = [];
            if ($old[$code]['name'] !== $colour['name']) {
                $differences[] = "renamed from {$old[$code]['name']}";
            }
            $differences = [...$differences, ...$this->differences($this->colourAttributes($old[$code]), $this->colourAttributes($colour))];
            if ($differences !== []) {
                $changes[] = "Changed colour {$colour['name']} (CODE {$code}): " . implode(', ', $differences);
            }
        }
        foreach ($old->diffKeys($new) as $code => $colour) {
            $changes[] = "Removed colour {$colour['name']} (CODE {$code})";
        }

        return $changes;
    }

    /**
     * @param Collection<string, array<string, mixed>> $old
     * @param Collection<string, array<string, mixed>> $new
     * @return list<string>
     */
    protected function avatarChanges(Collection $old, Collection $new): array
    {
        $changes = [];
        foreach ($new as $category => $avatar) {
            if (! $old->has($category)) {
                $changes[] = "Added avatar {$category} ({$avatar['file']})";
                continue;
            }
            $differences = $this->differences($this->avatarAttributes($old[$category]), $this->avatarAttributes($avatar));
            if ($differences !== []) {
                $changes[] = "Changed avatar {$category}: " . implode(', ', $differences);
            }
        }
        foreach ($old->diffKeys($new) as $category => $avatar) {
            $changes[] = "Removed avatar {$category} ({$avatar['file']})";
        }

        return $changes;
    }

    /**
     * Lines other than colours and avatars are compared as text, ignoring their order.
     *
     * @return list<string>
     */
    protected function otherChanges(ParsedPartCollection $old, ParsedPartCollection $new): array
    {
        $other = fn (ParsedPartCollection $lines): Collection => $lines
            ->whereNotIn('meta', ['colour', 'avatar'])
            ->where('linetype', '!=', 'blank')
            ->pluck('text')
            ->countBy();
        $oldCounts = $other($old);
        $newCounts = $other($new);
        $changed = $oldCounts->keys()
            ->merge($newCounts->keys())
            ->unique()
            ->sum(fn (string $text): int => abs($newCounts->get($text, 0) - $oldCounts->get($text, 0)));

        return $changed > 0 ? ["{$changed} other " . str('line')->plural($changed) . ' (header or comments) added or removed'] : [];
    }

    /**
     * @param array<string, ?string> $old
     * @param array<string, ?string> $new
     * @return list<string>
     */
    protected function differences(array $old, array $new): array
    {
        $differences = [];
        foreach ($new as $label => $value) {
            if ($old[$label] !== $value) {
                $differences[] = "{$label} " . ($old[$label] ?? 'none') . ' → ' . ($value ?? 'none');
            }
        }

        return $differences;
    }

    /**
     * @param array<string, mixed> $colour
     * @return array<string, ?string>
     */
    protected function colourAttributes(array $colour): array
    {
        preg_match('~\h((?:CHROME|PEARLESCENT|RUBBER|MATTE_METALLIC|METAL|MATERIAL)\b.*)$~u', $colour['text'], $material);

        return [
            'VALUE' => $colour['value'],
            'EDGE' => $colour['edge'],
            'ALPHA' => $colour['alpha'],
            'LUMINANCE' => $colour['luminance'],
            'material' => $material[1] ?? null,
        ];
    }

    /**
     * @param array<string, mixed> $avatar
     * @return array<string, ?string>
     */
    protected function avatarAttributes(array $avatar): array
    {
        return [
            'part' => $avatar['file'],
            'description' => $avatar['description'],
            'matrix' => implode(' ', [$avatar['a'], $avatar['b'], $avatar['c'], $avatar['d'], $avatar['e'], $avatar['f'], $avatar['g'], $avatar['h'], $avatar['i']]),
        ];
    }
}
