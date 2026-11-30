<?php

namespace App\Services\Parser;

use App\Enums\License;
use App\Enums\PartCategory;
use App\Enums\PartType;
use App\Enums\PartTypeQualifier;
use App\Enums\PreviewRotation;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Support\Collection;

/**
 * Parsed LDraw lines, in line order as ImprovedParser produces them.
 *
 * The lookups rely on that order: the first matching line is the one with the lowest line number,
 * so they stop at it instead of filtering and sorting every line. Comparisons are loose (==), as
 * Collection::where() and whereNotIn() make them.
 */
class ParsedPartCollection extends Collection
{
    /**
     * Meta commands that belong to the header.
     */
    protected const HEADER_METAS = [
        'description',
        'name',
        'author',
        'ldraworg',
        'license',
        'help',
        'category',
        'keywords',
        'cmdline',
        'preview',
        'history',
    ];

    public function __construct($items = [])
    {
        if (is_string($items)) {
            parent::__construct(app(ImprovedParser::class)->parse($items));
        } else {
            parent::__construct($items);
        }
    }

    public function getFirstMeta(string $meta, bool $validOnly = true): ?array
    {
        return $this->first(
            fn (array $line) => ($line['meta'] ?? null) == $meta && (! $validOnly || ($line['invalid'] ?? null) == false)
        );
    }

    public function description(): ?string
    {
        return Arr::get($this->getFirstMeta('description') ?? [], 'description');
    }

    public function descriptionPrefix(): ?string
    {
        return Arr::get($this->getFirstMeta('description') ?? [], 'prefix');
    }

    public function name(): ?string
    {
        return Arr::get($this->getFirstMeta('name') ?? [], 'name');
    }

    public function basepart(): ?string
    {
        return Arr::get($this->getFirstMeta('name') ?? [], 'basepart');
    }

    public function author(): ?array
    {
        $author = $this->getFirstMeta('author');
        if (is_null($author)) {
            return null;
        }

        $username = Arr::get($author, 'username');
        $realname = Arr::get($author, 'realname');

        $username = $username == '' ? null : $username;
        $realname = $realname == '' ? null : $realname;

        if (is_null($username) && is_null($realname)) {
            return null;
        }
        return compact('realname', 'username');
    }

    public function authorUser(): ?User
    {
        $author = $this->author();

        if (is_null($author)) {
            return null;
        }
        return User::query()->fromAuthor($author['username'], $author['realname'])->first();
    }

    public function type(): ?PartType
    {
        return PartType::tryFrom(Arr::get($this->getFirstMeta('ldraworg') ?? [], 'type') ?? '');
    }

    public function type_qualifier(): ?PartTypeQualifier
    {
        return PartTypeQualifier::tryFrom(Arr::get($this->getFirstMeta('ldraworg') ?? [], 'type_qualifier') ?? '');
    }

    public function license(): ?License
    {
        return License::tryFromText(Arr::get($this->getFirstMeta('license') ?? [], 'license', ''));
    }

    public function help(): ?array
    {
        $help = $this
            ->validMeta('help')
            ->pluck('help')
            ->map(fn (string $h) => trim($h))
            ->filter()
            ->values()
            ->all();
        return count($help) ? $help : null;
    }

    public function bfc(): ?array
    {
        $bodyStartLine = $this->bodyStartLine();
        $bfc = $this
            ->validMeta('bfc')
            ->map(fn (array $bfc) => [
                'line_number' => Arr::get($bfc, 'line_number'),
                'in_header' => Arr::get($bfc, 'line_number') < $bodyStartLine,
                'command' => Arr::get($bfc, 'bfc'),
                'winding' => Arr::get($bfc, 'winding'),
            ])
            ->values()
            ->all();
        return count($bfc) ? $bfc : null;
    }

    public function headerBfc(): ?string
    {
        $bfc = $this->headerLines()->getFirstMeta('bfc');
        if (is_null($bfc)) {
            return null;
        }
        return Arr::get($bfc, 'winding') ?? 'none';
    }

    public function category(): ?PartCategory
    {
        $meta = $this->getFirstMeta('category', false);
        if (!is_null($meta) && Arr::get($meta, 'invalid') === true) {
            return null;
        } elseif (!is_null($meta)) {
            return PartCategory::tryFrom(Arr::get($meta, 'category'));
        }

        return PartCategory::tryFrom(Arr::get($this->getFirstMeta('description') ?? [], 'category') ?? '');
    }

    public function keywords(): ?array
    {
        $keywords = $this
            ->validMeta('keywords')
            ->pluck('keywords')
            ->map(fn (string $keywords) => explode(',', $keywords))
            ->flatten()
            ->map(fn (string $keyword) => trim($keyword))
            ->filter()
            ->unique()
            ->values()
            ->all();
        return count($keywords) ? $keywords : null;
    }

    public function cmdline(): ?string
    {
        return Arr::get($this->getFirstMeta('cmdline') ?? [], 'cmdline');
    }

    public function preview(): ?string
    {
        $preview = $this->getFirstMeta('preview');
        if (is_null($preview)) {
            return null;
        }

        return "{$preview['color']} " .
            "{$preview['x1']} {$preview['y1']} {$preview['z1']} " .
            "{$preview['a']} {$preview['b']} {$preview['c']} " .
            "{$preview['d']} {$preview['e']} {$preview['f']} " .
            "{$preview['g']} {$preview['h']} {$preview['i']}";
    }

    public function previewRotation(): ?PreviewRotation
    {
        $preview = $this->getFirstMeta('preview');

        if (is_null($preview)) {
            return null;
        }

        return PreviewRotation::tryFrom($preview['rotation_matrix']);
    }

    public function history(): ?array
    {
        $history = $this
            ->validMeta('history')
            ->map(fn (array $hist) => [
                'date' => Arr::get($hist, 'date'),
                'realname' => Arr::get($hist, 'realname'),
                'username' => Arr::get($hist, 'username'),
                'comment' => Arr::get($hist, 'comment'),
            ])
            ->sortBy('date')
            ->values()
            ->all();
        return count($history) ? $history : null;
    }

    protected function getSubparts(): self
    {
        return $this
            ->pluck('file')
            ->merge($this->pluck('glossfile'))
            ->merge($this->pluck('line.file'))
            ->filter()
            ->map(fn (string $subpart) => Str::of($subpart)->lower()->trim()->toString())
            ->unique()
            ->sort();
    }

    public function subparts(): ?array
    {
        $subparts = $this
            ->getSubparts()
            ->values()
            ->all();
        return count($subparts) ? $subparts : null;
    }

    public function subpartFilenames(): ?array
    {
        $subparts = $this
            ->getSubparts()
            ->map(function (string $subpart) {
                $subpart = str_replace('\\', '/', $subpart);
                $isTexture = pathinfo($subpart, PATHINFO_EXTENSION) === 'png';

                return [
                    $isTexture ? 'parts/textures/' . $subpart : 'parts/' . $subpart,
                    $isTexture ? 'p/textures/'     . $subpart : 'p/'     . $subpart,
                ];
            })
            ->flatMap(fn ($paths) => $paths)
            ->all();
        return count($subparts) ? $subparts : null;
    }

    public function hasInvalidLines(): bool
    {
        return $this->contains(fn (array $line) => ($line['invalid'] ?? null) == true);
    }

    public function allLinesValid(): bool
    {
        return ! $this->hasInvalidLines();
    }

    public function invalidLineNumbers(): array
    {
        return $this
            ->filter(fn (array $line) => ($line['invalid'] ?? null) == true)
            ->pluck('line_number')
            ->values()
            ->all();
    }

    public function hasInvalidHistory(): bool
    {
        return $this->hasInvalidMeta('history');
    }

    public function hasInvalidPreview(): bool
    {
        return $this->hasInvalidMeta('preview');
    }

    /**
     * The line number of the first line that is not part of the header, or the line after the last line.
     */
    public function bodyStartLine(): int
    {
        foreach ($this->items as $line) {
            if (($line['linetype'] ?? null) != 'blank' &&
                ! in_array($line['meta'] ?? null, self::HEADER_METAS) &&
                ! in_array($line['bfc'] ?? null, ['CERTIFY', 'NOCERTIFY'])
            ) {
                return $line['line_number'];
            }
        }

        return ($this->max('line_number') ?? 1) + 1;
    }

    public function headerLines(): self
    {
        $bodyStartLine = $this->bodyStartLine();

        return $this->filter(fn (array $line) => $line['line_number'] < $bodyStartLine);
    }

    public function headerText(): string
    {
        return $this
            ->headerLines()
            ->pluck('text')
            ->implode("\n");
    }

    public function bodyLines(): self
    {
        $bodyStartLine = $this->bodyStartLine();

        return $this->filter(fn (array $line) => $line['line_number'] >= $bodyStartLine);
    }

    public function bodyText(): string
    {
        return $this
            ->bodyLines()
            ->pluck('text')
            ->implode("\n");
    }

    public function lastSuffixStartsWith(string $letter): bool
    {
        $nameRaw = $this->getFirstMeta('name');
        if (is_null($nameRaw) || is_null(Arr::get($nameRaw, 'suffixes')) || Arr::get($nameRaw, 'suffixes_invalid') === true) {
            return false;
        }

        $suffixes = Arr::get($nameRaw, 'suffixes');
        $suffix_num = count($suffixes);
        if ($suffix_num == 1) {
            return  Str::startsWith($suffixes[0], $letter);
        } elseif (Str::startsWith($suffixes[$suffix_num - 1], '-')) {
            return Str::startsWith($suffixes[$suffix_num - 2], $letter);
        }
        return  Str::startsWith($suffixes[$suffix_num - 1], $letter);
    }

    public function isPattern(): bool
    {
        return $this->type()?->inPartsFolder() && $this->lastSuffixStartsWith('p');
    }

    public function isComposite(): bool
    {
        return $this->type()?->inPartsFolder() && $this->lastSuffixStartsWith('c');
    }

    /**
     * The valid lines for a meta command.
     */
    protected function validMeta(string $meta): self
    {
        return $this->filter(fn (array $line) => ($line['meta'] ?? null) == $meta && ($line['invalid'] ?? null) == false);
    }

    protected function hasInvalidMeta(string $meta): bool
    {
        return $this->contains(fn (array $line) => ($line['meta'] ?? null) == $meta && ($line['invalid'] ?? null) == true);
    }

}
