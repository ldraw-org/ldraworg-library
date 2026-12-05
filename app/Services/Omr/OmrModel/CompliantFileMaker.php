<?php

namespace App\Services\Omr\OmrModel;

use App\Enums\License;
use App\Models\Omr\Set;
use App\Models\Part\Part;
use App\Enums\PartCategory;
use App\Models\User;
use App\Services\Omr\Set\Writer as SetWriter;
use App\Services\Parser\ImprovedParser;
use App\Services\Parser\ParsedPartCollection;
use App\Services\Part\GenerateHeader;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Rewrites an LDraw model as an MPD that follows the Official Model Repository specification:
 * the MPD and its model files are named after the set, every model file gets the standard OMR header,
 * references to moved parts point to where they moved, and unofficial parts are embedded under
 * set-prefixed names with their header unchanged. Parts the MPD already has also get the set prefix
 * and are otherwise kept as they are, apart from references to renamed files. Data files get the set
 * prefix on their !DATA line, and !TEXMAP lines follow them.
 *
 * Kinds: model files, parts and data files the upload has, and library parts this adds.
 *
 * @phpstan-type ModelFile array{name: string, lines: list<string>, kind: 'model'|'part'|'data'|'library'}
 * @phpstan-type Placement array{file: string, colour: string, position: list<float>, matrix: list<float>}
 * @phpstan-type Details array{set: Set, sub_model_name?: ?string, theme?: ?string, author: string, license: License, embed_unofficial?: bool, remove_official?: bool, update_unofficial?: bool}
 */
class CompliantFileMaker
{
    /**
     * The licenses an OMR model may be under.
     */
    public const LICENSES = [License::CC_BY_4, License::CC0];

    /**
     * A header line giving the file's LDraw.org status, after its spaces are made single.
     */
    protected const STATUS_LINE = '~^0 (?:!?LDRAW_ORG\b|Un-?official Model\b|Official Model\b)~i';

    /**
     * Header metas replaced or carried over into the new header. The first line of a file is also
     * header when it is a description.
     */
    protected const HEADER_LINE = '~^0\h+(?:Name:|Author:|!?LDRAW_ORG\b|Un-?official\h+Model\b|Official\h+Model\b|!LICENSE\b|!THEME\b|!KEYWORDS\b|!HISTORY\b|!CATEGORY\b|!CMDLINE\b)~i';

    /**
     * First words of type 0 lines that are commands, not a description.
     */
    protected const COMMANDS = ['STEP', 'ROTSTEP', 'BFC', 'CLEAR', 'PAUSE', 'PRINT', 'WRITE', 'SAVE', 'GHOST', 'MLCAD', 'LPUB', 'BUFEXCHG', 'NOFILE', 'FILE'];

    /**
     * Type 1 lines: indent, colour, the twelve placement numbers and the file.
     */
    protected const TYPE_1 = '~^(\h*)1\h+(\S+)((?:\h+\S+){12})\h+(.+?)$~';

    /**
     * !TEXMAP START and NEXT lines: everything before the texture file, the texture file, and the
     * optional GLOSSMAP keyword and glossmap file.
     */
    protected const TEXMAP = '~^(\h*0\h+!TEXMAP\h+(?:START|NEXT)\h+\S+(?:\h+[-+]?(?:\d+\.?\d*|\.\d+)(?:[eE][-+]?\d+)?(?=\h))+\h+)(.+?)(?:(\h+GLOSSMAP\h+)(.+?))?$~i';

    /**
     * Decimal places of the numbers in a line placing the part a moved part moved to.
     */
    protected const DECIMAL_PLACES = 6;

    /**
     * A set number prefix on a part or data file name, which may come before or after its folder.
     */
    protected const SET_PREFIX = '\\d+(?:-\\d+)?\\h+-\\h+';

    public function __construct(
        protected UploadChecker $checker,
        protected SetWriter $setWriter,
    ) {
    }

    /**
     * What the file says about itself: the set its name gives, the library user its main model's
     * author is, the license its model files share if that is one an OMR model may have, and its theme.
     * The main model's author is also given as written, for when it is not a library user.
     * A set not in the OMR yet is added from the Rebrickable downloads, never the API.
     * Also lists the embedded parts that are now official and those the Parts Tracker has changed.
     *
     * @return array{set: ?Set, user: ?User, author_name: ?string, author_username: ?string, license: ?License, theme: ?string, official_parts: list<string>, changed_parts: list<string>}
     */
    public function detailsFromFile(string $contents, string $filename): array
    {
        $files = $this->splitFiles($contents, $filename);
        $checker = $this->checker;
        $setNumber = $checker->setNumber($filename) ?? $checker->setNumber($files[0]['name'] ?? '');
        $main = new ParsedPartCollection(implode("\n", $files[0]['lines'] ?? []));
        $author = $main->author();
        $status = $this->embeddedPartStatus($files);

        return [
            'set' => is_null($setNumber) ? null : $this->setWriter->findFromSetNumber($setNumber, createIfMissing: true, useApi: false),
            'user' => $main->authorUser(),
            'author_name' => $author['realname'] ?? null,
            'author_username' => $author['username'] ?? null,
            'license' => $this->licenseOf($files),
            'theme' => $this->fileTheme($contents),
            'official_parts' => array_keys($status['official']),
            'changed_parts' => array_keys($status['changed']),
        ];
    }

    /**
     * The license the file's model files share, if it is one an OMR model may have.
     */
    public function fileLicense(string $contents, string $filename): ?License
    {
        return $this->licenseOf($this->splitFiles($contents, $filename));
    }

    /**
     * @param list<ModelFile> $files
     */
    protected function licenseOf(array $files): ?License
    {
        $licenses = collect($files)
            ->where('kind', 'model')
            ->map(fn (array $file): ?License => License::tryFromText($this->licenseText($file['lines']) ?? ''))
            ->unique();

        return $licenses->count() === 1 && in_array($licenses->first(), self::LICENSES, true) ? $licenses->first() : null;
    }

    /**
     * The theme of the first !THEME line.
     */
    protected function fileTheme(string $contents): ?string
    {
        return preg_match('~^\h*0\h+!THEME\h+(.+?)\h*$~mi', $contents, $theme) ? $theme[1] : null;
    }

    /**
     * Without a theme in the details, the file's own theme is kept, else the set's theme is used.
     *
     * @param Details $details
     * @return array{filename: string, contents: string, renamed: array<string, string>, moved: array<string, string>, removed: array<string, string>, updated: list<string>, embedded: list<string>, warnings: list<string>}
     */
    public function make(string $contents, string $filename, array $details): array
    {
        $setNumber = $this->omrSetNumber($details['set']->number);
        $details['theme'] = filled($details['theme'] ?? null) ? $details['theme'] : ($this->fileTheme($contents) ?? $details['set']->theme?->name);
        $files = $this->splitFiles($contents, $filename);
        $warnings = [];

        $removed = [];
        $updated = [];
        $status = $this->embeddedPartStatus($files);
        if ($status['missing'] !== []) {
            $warnings[] = 'Embedded parts not in the LDraw library or on the Parts Tracker, check they still work with the current library: ' . implode(', ', $status['missing']);
        }
        if ($details['remove_official'] ?? false) {
            [$files, $removed] = $this->removeOfficialParts($files, $status['official']);
        }
        if ($details['update_unofficial'] ?? false) {
            [$files, $updated] = $this->updateChangedParts($files, $status['changed']);
        }

        [$files, $moved] = $this->replaceMovedParts($files);
        [$embedded, $libraryWarnings] = $this->libraryParts($files, $details['embed_unofficial'] ?? true);
        $warnings = [...$warnings, ...$libraryWarnings];
        $files = [...$files, ...$embedded];

        $names = $this->newNames($files, $setNumber);
        $submodels = collect($files)
            ->where('kind', 'model')
            ->map(fn (array $file): string => $this->key($names[$this->key($file['name'])]))
            ->values()
            ->all();

        $output = [];
        foreach ($files as $file) {
            if ($file['kind'] === 'data') {
                $output[] = implode("\n", ['0 !DATA ' . $names[$this->key($file['name'])], ...array_slice($file['lines'], 1)]);
                continue;
            }

            $lines = $this->renameReferences($file['lines'], $names);
            if ($file['kind'] === 'model') {
                $mirrored = $this->mirroredPartCount($lines, $submodels);
                if ($mirrored > 0) {
                    $warnings[] = "{$names[$this->key($file['name'])]} has {$mirrored} mirrored " . Str::plural('part', $mirrored) . ', mirroring is strongly discouraged';
                }
                $lines = $this->modelFile($lines, $names[$this->key($file['name'])], $setNumber, $details);
            } else {
                $lines[0] = '0 FILE ' . $names[$this->key($file['name'])];
            }
            $output[] = implode("\n", $lines);
        }

        $renamed = [];
        foreach ($files as $file) {
            $new = $names[$this->key($file['name'])] ?? null;
            if (! is_null($new) && $new !== $file['name']) {
                $renamed[$file['name']] = $new;
            }
        }

        return [
            'filename' => $this->mpdFilename($details['set'], $details['sub_model_name'] ?? null),
            'contents' => ImprovedParser::dosLineEndings(implode("\n\n", $output) . "\n"),
            'renamed' => $renamed,
            'moved' => $moved,
            'removed' => $removed,
            'updated' => $updated,
            'embedded' => array_map(fn (array $file): string => $file['name'], $embedded),
            'warnings' => $warnings,
        ];
    }

    /**
     * The set number as the OMR writes it: the first set with a number has no "-1" qualifier.
     */
    protected function omrSetNumber(string $number): string
    {
        return preg_replace('~-1$~', '', trim($number));
    }

    /**
     * The files of an MPD, or the single file of an LDR/DAT. Lines outside a file are dropped.
     *
     * @return list<ModelFile>
     */
    protected function splitFiles(string $contents, string $filename): array
    {
        $lines = explode("\n", ImprovedParser::unixLineEndings(ImprovedParser::fixEncoding($contents)));
        $lines = array_map(fn (string $line): string => rtrim($line), $lines);

        if (! preg_grep('~^\h*0\h+FILE\h+\S~i', $lines)) {
            $lines[0] = preg_replace('~^\x{FEFF}~u', '', $lines[0]);
            array_unshift($lines, '0 FILE ' . basename($filename));
        }

        $files = [];
        $current = null;
        foreach ($lines as $line) {
            if (preg_match('~^\h*0\h+(FILE|!DATA)\h+(.+?)\h*$~i', $line, $match)) {
                $files[] = $current;
                $current = ['name' => $match[2], 'lines' => [$line], 'kind' => strtoupper($match[1]) === 'FILE' ? 'model' : 'data'];
            } elseif (preg_match('~^\h*0\h+NOFILE\h*$~i', $line)) {
                $files[] = $current;
                $current = null;
            } elseif (! is_null($current)) {
                $current['lines'][] = $line;
            }
        }
        $files[] = $current;

        return collect($files)
            ->filter()
            ->map(function (array $file, int $index): array {
                while (count($file['lines']) > 1 && end($file['lines']) === '') {
                    array_pop($file['lines']);
                }
                if ($file['kind'] === 'model' && $this->isPart($file, $index === 0)) {
                    $file['kind'] = 'part';
                }
                return $file;
            })
            ->values()
            ->all();
    }

    /**
     * @param ModelFile $file
     */
    protected function isPart(array $file, bool $isFirst): bool
    {
        $ldrawOrg = preg_grep('~^\h*0\h+!LDRAW_ORG\h+~i', $file['lines']);
        if ($ldrawOrg) {
            return ! Str::contains(reset($ldrawOrg), 'model', true);
        }

        return ! $isFirst && Str::endsWith(Str::lower($file['name']), '.dat');
    }

    /**
     * Unofficial parts the model files reference that the MPD does not have, with their unofficial
     * subfiles, and warnings for the parts that are not embedded. Parts the MPD already has are
     * left to their author, so their references are not followed.
     *
     * @param list<ModelFile> $files
     * @return array{0: list<ModelFile>, 1: list<string>}
     */
    protected function libraryParts(array $files, bool $embed): array
    {
        $inFile = $this->inFileKeys($files);
        $referenced = $this->modelReferences($files, ['model', 'library'])->diff($inFile)->values();

        if ($referenced->isEmpty()) {
            return [[], []];
        }

        $parts = Part::query()
            ->whereIn('filename', $referenced->flatMap(fn (string $name): array => ["parts/{$name}", "p/{$name}"]))
            ->get()
            ->groupBy(fn (Part $part): string => $this->key($part->meta_name));

        $unofficial = new Collection();
        $missing = [];
        foreach ($referenced as $name) {
            $found = $parts->get($name, new Collection());
            if ($found->contains(fn (Part $part): bool => $part->isOfficial())) {
                continue;
            }
            if ($found->isEmpty()) {
                $missing[] = $name;
            } else {
                $unofficial->push($found->first());
            }
        }

        $warnings = [];
        if ($missing !== []) {
            $warnings[] = 'Not found in the LDraw library or the Parts Tracker, use a substitute: ' . implode(', ', $missing);
        }

        if ($unofficial->isEmpty()) {
            return [[], $warnings];
        }

        if (! $embed) {
            $warnings[] = 'Unofficial parts must be included in the MPD: ' . $unofficial->map(fn (Part $part): string => $part->meta_name)->implode(', ');
            return [[], $warnings];
        }

        $embedded = Part::with('body')
            ->unofficial()
            ->whereIn('id', $unofficial->flatMap(fn (Part $part) => $part->descendantsAndSelf()->unofficial()->pluck('id'))->unique())
            ->orderBy('filename')
            ->get()
            ->reject(fn (Part $part): bool => $inFile->contains($this->partKey($part)))
            ->map(fn (Part $part): array => $part->isTexmap()
                ? [
                    'name' => basename($part->filename),
                    'lines' => explode("\n", rtrim($part->get(false, true))),
                    'kind' => 'data',
                ]
                : [
                    'name' => $part->meta_name,
                    'lines' => ["0 FILE {$part->meta_name}", ...explode("\n", rtrim(ImprovedParser::unixLineEndings($part->get(false))))],
                    'kind' => 'library',
                ])
            ->values()
            ->all();

        return [$embedded, $warnings];
    }

    /**
     * New names of the files, keyed by the old name's key. Parts and data files get the set prefix
     * unless they have it, before or after their folder.
     *
     * @param list<ModelFile> $files
     * @return array<string, string>
     */
    protected function newNames(array $files, string $setNumber): array
    {
        $names = [];
        $used = [];
        foreach ($files as $file) {
            if ($file['kind'] !== 'model') {
                $new = preg_match('~^(?:[^/]*/)*' . preg_quote(Str::lower("{$setNumber} - "), '~') . '~', $this->key($file['name']))
                    ? $file['name']
                    : "{$setNumber} - {$file['name']}";
            } else {
                $individual = $this->individualName($file['name'], $setNumber);
                $new = "{$setNumber} - {$individual}.ldr";
                for ($i = 2; in_array(Str::lower($new), $used, true); $i++) {
                    $new = "{$setNumber} - {$individual} {$i}.ldr";
                }
            }

            $used[] = Str::lower($new);
            $names[$this->key($file['name'])] = $new;
        }

        // A part or data file is also found by its library name, as an updated part refers to it
        foreach ($files as $file) {
            if ($file['kind'] !== 'model') {
                $names[$this->key($this->libraryName($file['name']))] ??= $names[$this->key($file['name'])];
            }
        }

        return $names;
    }

    /**
     * The author's name for a model file, without its extension or any set number prefix.
     */
    protected function individualName(string $name, string $setNumber): string
    {
        $base = Str::before($setNumber, '-');
        $individual = Str::of($name)
            ->replace('\\', '/')
            ->afterLast('/')
            ->replaceMatches('~\.(ldr|dat|mpd)$~i', '')
            ->replaceMatches('~^' . preg_quote($base, '~') . '(?:-\d+)?\h*(?:-\h*|$)~', '')
            ->trim()
            ->toString();

        return $individual === '' ? 'Main' : $individual;
    }

    /**
     * Renames the files type 1 lines place and the textures and glossmaps !TEXMAP lines use.
     *
     * @param list<string> $lines
     * @param array<string, string> $names
     * @return list<string>
     */
    protected function renameReferences(array $lines, array $names): array
    {
        $rename = fn (string $name): string => $names[$this->key($name)] ?? $name;

        return array_map(
            fn (string $line): string => preg_replace_callback(
                self::TEXMAP,
                fn (array $match): string => $match[1] . $rename($match[2]) . (isset($match[4]) ? $match[3] . $rename($match[4]) : ''),
                preg_replace_callback(
                    '~^(\h*1(?:\h+\S+){13}\h+)(.+?)$~',
                    fn (array $match): string => $match[1] . $rename($match[2]),
                    $line,
                ),
            ),
            $lines,
        );
    }

    /**
     * Mirrored placements of anything but this file's own submodels.
     *
     * @param list<string> $lines
     * @param list<string> $submodels Keys of the new names of the model files in the MPD
     */
    protected function mirroredPartCount(array $lines, array $submodels): int
    {
        return collect($lines)
            ->filter(fn (string $line): bool => (bool) preg_match('~^\h*1\h~', $line))
            ->map(fn (string $line): array => preg_split('~\h+~', trim($line), 15))
            ->filter(fn (array $fields): bool => count($fields) === 15 && ! in_array($this->key($fields[14]), $submodels, true))
            ->filter(function (array $fields): bool {
                [$a, $b, $c, $d, $e, $f, $g, $h, $i] = array_map('floatval', array_slice($fields, 5, 9));
                return $a * ($e * $i - $f * $h) - $b * ($d * $i - $f * $g) + $c * ($d * $h - $e * $g) < 0;
            })
            ->count();
    }

    /**
     * A model file with the standard OMR header in place of its old one, under the given author and
     * license. Keywords and history are kept.
     *
     * @param list<string> $lines The file's lines, starting with its 0 FILE line
     * @param Details $details
     * @return list<string>
     */
    protected function modelFile(array $lines, string $newName, string $setNumber, array $details): array
    {
        [$header, $body] = $this->splitHeader($lines);
        $theme = trim($details['theme'] ?? '');

        return $this->joinHeader(
            [
                "0 FILE {$newName}",
                '0 ' . Str::chopStart(Str::chopEnd($newName, '.ldr'), "{$setNumber} - "),
                "0 Name: {$newName}",
                "0 Author: {$details['author']}",
                '0 !LDRAW_ORG Unofficial_Model',
                $details['license']->ldrawString(),
            ],
            [...($theme === '' ? [] : ["0 !THEME {$theme}"]), ...preg_grep('~^0 !KEYWORDS ~', $header)],
            array_values(preg_grep('~^0 !HISTORY ~', $header)),
            $body,
        );
    }

    /**
     * The keywords and history of the main model, the first model file, with history as edit form rows.
     *
     * @return array{keywords: list<string>, history: list<array{date: string, author: string, comment: string}>}
     */
    public function mainModelHeader(string $contents, string $filename): array
    {
        $main = collect($this->splitFiles($contents, $filename))->firstWhere('kind', 'model');
        $parsed = new ParsedPartCollection(implode("\n", $main['lines'] ?? []));

        return [
            'keywords' => $parsed->keywords() ?? [],
            'history' => collect($parsed->history() ?? [])
                ->map(fn (array $history): array => [
                    'date' => $history['date'],
                    'author' => is_null($history['username']) ? "{{$history['realname']}}" : "[{$history['username']}]",
                    'comment' => $history['comment'],
                ])
                ->all(),
        ];
    }

    /**
     * The file as the repository keeps it: every model file has the Model status, and the main model,
     * the first model file, has the given keywords and history in place of its own. Parts and data
     * files are unchanged.
     *
     * @param iterable<string> $keywords
     * @param iterable<array{date: mixed, author: string, comment: string}> $history
     */
    public function repositoryFile(string $contents, string $filename, iterable $keywords, iterable $history): string
    {
        $output = [];
        $isMain = true;
        foreach ($this->splitFiles($contents, $filename) as $file) {
            if ($file['kind'] === 'model') {
                $file['lines'] = $this->repositoryModelFile(
                    $file['lines'],
                    $isMain ? GenerateHeader::keywordLines($keywords) : null,
                    $isMain ? $this->historyLines($history) : null,
                );
                $isMain = false;
            }
            $output[] = implode("\n", $file['lines']);
        }

        return ImprovedParser::dosLineEndings(implode("\n\n", $output) . "\n");
    }

    /**
     * A model file with the Model status, which replaces its status line or follows its name and
     * author when it has none. Keywords and history are replaced when given.
     *
     * @param list<string> $lines The file's lines, starting with its 0 FILE line
     * @param ?list<string> $keywords
     * @param ?list<string> $history
     * @return list<string>
     */
    protected function repositoryModelFile(array $lines, ?array $keywords, ?array $history): array
    {
        [$header, $body] = $this->splitHeader($lines);
        $top = [$lines[0]];
        $hasStatus = false;
        foreach ($header as $line) {
            if (preg_match(self::STATUS_LINE, $line)) {
                if (! $hasStatus) {
                    $top[] = '0 !LDRAW_ORG Model';
                }
                $hasStatus = true;
            } elseif (! preg_match('~^0 !(?:THEME|KEYWORDS|HISTORY) ~', $line)) {
                $top[] = $line;
            }
        }
        if (! $hasStatus) {
            $after = array_key_last(preg_grep('~^0 (?:Name|Author):~i', $top))
                ?? (isset($top[1]) && $this->isDescription($top[1]) ? 1 : 0);
            array_splice($top, $after + 1, 0, ['0 !LDRAW_ORG Model']);
        }

        return $this->joinHeader(
            $top,
            [...preg_grep('~^0 !THEME ~', $header), ...($keywords ?? preg_grep('~^0 !KEYWORDS ~', $header))],
            $history ?? array_values(preg_grep('~^0 !HISTORY ~', $header)),
            $body,
        );
    }

    /**
     * !HISTORY lines for the history edit form rows.
     *
     * @param iterable<array{date: mixed, author: string, comment: string}> $history
     * @return list<string>
     */
    protected function historyLines(iterable $history): array
    {
        return collect($history)
            ->map(fn (array $row): string => '0 !HISTORY ' . Carbon::parse($row['date'])->toDateString() . " {$row['author']} " . Str::squish($row['comment']))
            ->values()
            ->all();
    }

    /**
     * A file's header, as its lines that are not blank with single spaces, and its body without
     * leading blank lines.
     *
     * @param list<string> $lines The file's lines, starting with its 0 FILE line
     * @return array{0: list<string>, 1: list<string>}
     */
    protected function splitHeader(array $lines): array
    {
        $body = array_slice($lines, 1);
        $header = [];

        $start = 0;
        foreach ($body as $index => $line) {
            $line = preg_replace('~\h+~', ' ', trim($line));
            $isDescription = $index === $start && $this->isDescription($line);
            if ($line !== '' && ! $isDescription && ! preg_match(self::HEADER_LINE, $line)) {
                break;
            }
            $start = $line === '' && $index === $start ? $index + 1 : $start;

            if ($line !== '') {
                $header[] = $line;
            }
            unset($body[$index]);
        }

        $body = array_values($body);
        while ($body !== [] && $body[0] === '') {
            array_shift($body);
        }

        return [$header, $body];
    }

    /**
     * The header's top lines, then its meta lines, history and body, each section after a blank line.
     *
     * @param list<string> $top
     * @param array<string> $meta
     * @param list<string> $history
     * @param list<string> $body
     * @return list<string>
     */
    protected function joinHeader(array $top, array $meta, array $history, array $body): array
    {
        $lines = $top;
        foreach ([array_values($meta), $history, $body] as $section) {
            if ($section !== []) {
                $lines = [...$lines, '', ...$section];
            }
        }

        return $lines;
    }

    /**
     * The text of the first !LICENSE line.
     *
     * @param list<string> $lines
     */
    protected function licenseText(array $lines): ?string
    {
        foreach ($lines as $line) {
            if (preg_match('~^\h*0\h+!LICENSE\h+(.*?)\h*$~', $line, $match)) {
                return preg_replace('~\h+~', ' ', $match[1]);
            }
        }

        return null;
    }

    protected function isDescription(string $line): bool
    {
        if (! preg_match('~^0 (\S+)~', $line, $match) || preg_match(self::HEADER_LINE, $line)) {
            return false;
        }

        return ! Str::startsWith($match[1], ['!', '//']) && ! in_array(strtoupper($match[1]), self::COMMANDS, true);
    }

    /**
     * @param list<string> $lines
     * @return list<string>
     */
    /**
     * Keys of the files the model files reference.
     *
     * @param list<ModelFile> $files
     * @param list<string> $kinds The kinds of file to look in
     * @return Collection<int, string>
     */
    protected function modelReferences(array $files, array $kinds = ['model']): Collection
    {
        return collect($files)
            ->whereIn('kind', $kinds)
            ->flatMap(fn (array $file): array => $file['lines'])
            ->map(fn (string $line): ?string => preg_match(self::TYPE_1, $line, $match) ? $this->key($match[4]) : null)
            ->filter()
            ->unique()
            ->values();
    }

    /**
     * Points the model files' references to moved parts at the parts they moved to, placed as the
     * moved part places them. A line only changes its file name when the move does not reposition
     * or recolour the part.
     *
     * @param list<ModelFile> $files
     * @return array{0: list<ModelFile>, 1: array<string, string>} The files and the moved parts' new names
     */
    protected function replaceMovedParts(array $files): array
    {
        $targets = $this->movedTargets($this->modelReferences($files)->diff($this->inFileKeys($files))->values()->all());
        if ($targets === []) {
            return [$files, []];
        }

        $moved = [];
        foreach ($files as &$file) {
            if ($file['kind'] !== 'model') {
                continue;
            }
            foreach ($file['lines'] as &$line) {
                if (! preg_match(self::TYPE_1, $line, $match) || ! isset($targets[$this->key($match[4])])) {
                    continue;
                }

                $target = $targets[$this->key($match[4])];
                $moved[$match[4]] = $target['file'];
                if ($this->isIdentity($target)) {
                    $line = substr($line, 0, -strlen($match[4])) . $target['file'];
                    continue;
                }

                $numbers = array_map('floatval', preg_split('~\h+~', trim($match[3])));
                $placed = $this->compose(
                    ['file' => $match[4], 'colour' => $match[2], 'position' => array_slice($numbers, 0, 3), 'matrix' => array_slice($numbers, 3, 9)],
                    $target,
                );
                $line = $match[1] . implode(' ', [
                    '1',
                    $placed['colour'],
                    ...array_map(fn (float $number): string => $this->number($number), [...$placed['position'], ...$placed['matrix']]),
                    $placed['file'],
                ]);
            }
            unset($line);
        }
        unset($file);

        return [$files, $moved];
    }

    /**
     * Where each moved part moved to, following moves of moved parts, as the placement of the final
     * part relative to the moved one. The official part is used when the tracker also has one.
     *
     * @param list<string> $names Keys of referenced files
     * @return array<string, Placement>
     */
    protected function movedTargets(array $names): array
    {
        $steps = [];
        for ($pending = $names, $depth = 0; $pending !== [] && $depth < 10; $depth++) {
            $parts = Part::with('body')
                ->whereIn('filename', collect($pending)->flatMap(fn (string $name): array => ["parts/{$name}", "p/{$name}"]))
                ->get()
                ->sortBy(fn (Part $part): int => $part->isOfficial() ? 0 : 1)
                ->unique(fn (Part $part): string => $this->key($part->meta_name))
                ->filter(fn (Part $part): bool => $part->category === PartCategory::Moved);

            $pending = [];
            foreach ($parts as $part) {
                foreach (explode("\n", ImprovedParser::unixLineEndings($part->body->body ?? '')) as $line) {
                    if (preg_match(self::TYPE_1, trim($line), $match)) {
                        $numbers = array_map('floatval', preg_split('~\h+~', trim($match[3])));
                        $steps[$this->key($part->meta_name)] = ['file' => $match[4], 'colour' => $match[2], 'position' => array_slice($numbers, 0, 3), 'matrix' => array_slice($numbers, 3, 9)];
                        if (! isset($steps[$this->key($match[4])])) {
                            $pending[] = $this->key($match[4]);
                        }
                        break;
                    }
                }
            }
        }

        $targets = [];
        foreach (array_keys($steps) as $name) {
            $target = $steps[$name];
            $seen = [$name];
            while (isset($steps[$this->key($target['file'])]) && ! in_array($this->key($target['file']), $seen, true)) {
                $seen[] = $this->key($target['file']);
                $target = $this->compose($target, $steps[$this->key($target['file'])]);
            }
            $targets[$name] = $target;
        }

        return $targets;
    }

    /**
     * The child placed within the parent: its colour unless that is 16, the parent's main colour.
     *
     * @param Placement $parent
     * @param Placement $child
     * @return Placement
     */
    protected function compose(array $parent, array $child): array
    {
        [$a, $b, $c, $d, $e, $f, $g, $h, $i] = $parent['matrix'];
        $m = $child['matrix'];
        [$x, $y, $z] = $child['position'];

        return [
            'file' => $child['file'],
            'colour' => $child['colour'] === '16' ? $parent['colour'] : $child['colour'],
            'position' => [
                $parent['position'][0] + $a * $x + $b * $y + $c * $z,
                $parent['position'][1] + $d * $x + $e * $y + $f * $z,
                $parent['position'][2] + $g * $x + $h * $y + $i * $z,
            ],
            'matrix' => [
                $a * $m[0] + $b * $m[3] + $c * $m[6], $a * $m[1] + $b * $m[4] + $c * $m[7], $a * $m[2] + $b * $m[5] + $c * $m[8],
                $d * $m[0] + $e * $m[3] + $f * $m[6], $d * $m[1] + $e * $m[4] + $f * $m[7], $d * $m[2] + $e * $m[5] + $f * $m[8],
                $g * $m[0] + $h * $m[3] + $i * $m[6], $g * $m[1] + $h * $m[4] + $i * $m[7], $g * $m[2] + $h * $m[5] + $i * $m[8],
            ],
        ];
    }

    /**
     * @param Placement $placement
     */
    protected function isIdentity(array $placement): bool
    {
        return $placement['colour'] === '16'
            && $placement['position'] == [0, 0, 0]
            && $placement['matrix'] == [1, 0, 0, 0, 1, 0, 0, 0, 1];
    }

    protected function number(float $number): string
    {
        $formatted = rtrim(rtrim(number_format(round($number, self::DECIMAL_PLACES), self::DECIMAL_PLACES, '.', ''), '0'), '.');

        return $formatted === '-0' ? '0' : $formatted;
    }

    /**
     * The OMR filename of a set's model: "number - name.mpd", with " - sub model name" for an alternate
     * model, without the characters a filename cannot have.
     */
    public function mpdFilename(Set $set, ?string $subModelName = null): string
    {
        $name = "{$this->omrSetNumber($set->number)} - {$set->name}" . (filled($subModelName) ? " - {$subModelName}" : '');

        return trim(str_replace(['/', '\\', ':', '*', '?', '"', '<', '>', '|'], '', $name)) . '.mpd';
    }

    /**
     * Keys of the files in the MPD, with the library names of its parts and data files.
     *
     * @param list<ModelFile> $files
     * @return Collection<int, string>
     */
    protected function inFileKeys(array $files): Collection
    {
        return collect($files)
            ->flatMap(fn (array $file): array => $file['kind'] === 'model'
                ? [$this->key($file['name'])]
                : [$this->key($file['name']), $this->key($this->libraryName($file['name']))])
            ->unique()
            ->values();
    }

    /**
     * An embedded part's or data file's name in the library, without any set prefix before or after
     * its folder.
     */
    protected function libraryName(string $name): string
    {
        $name = preg_replace('~^' . self::SET_PREFIX . '~', '', trim($name));

        return preg_replace('~^((?:[^\\\\/]*[\\\\/])*)' . self::SET_PREFIX . '~', '$1', $name);
    }

    /**
     * A library part's key as an MPD names it: without its folder, and textures without theirs.
     */
    protected function partKey(Part $part): string
    {
        return $this->key(preg_replace('~^(?:parts|p)/(?:textures/)?~', '', $part->filename));
    }

    /**
     * The embedded parts and data files the library now has as official parts, with the official
     * name, those still unofficial whose Parts Tracker version differs, with that version, and those
     * neither has.
     *
     * @param list<ModelFile> $files
     * @return array{official: array<string, string>, changed: array<string, Part>, missing: list<string>} Keyed by, or listing, the embedded name
     */
    protected function embeddedPartStatus(array $files): array
    {
        $status = ['official' => [], 'changed' => [], 'missing' => []];
        $embedded = collect($files)->whereIn('kind', ['part', 'data']);
        if ($embedded->isEmpty()) {
            return $status;
        }

        $parts = Part::with('body')
            ->whereIn('filename', $embedded->flatMap(function (array $file): array {
                $name = $this->key($this->libraryName($file['name']));

                return $file['kind'] === 'data' ? ["parts/textures/{$name}", "p/textures/{$name}"] : ["parts/{$name}", "p/{$name}"];
            }))
            ->get()
            ->groupBy(fn (Part $part): string => $this->partKey($part));

        $libraryNames = $embedded
            ->mapWithKeys(fn (array $file): array => [$this->key($file['name']) => $this->libraryName($file['name'])])
            ->all();

        foreach ($embedded as $file) {
            $found = $parts->get($this->key($this->libraryName($file['name'])), new Collection());
            if ($found->isEmpty()) {
                $status['missing'][] = $file['name'];
            } elseif ($found->contains(fn (Part $part): bool => $part->isOfficial())) {
                $status['official'][$file['name']] = $this->libraryName($file['name']);
            } elseif (($part = $found->first()) && $this->contentOf($file, $libraryNames) !== $this->contentOf($this->trackerFile($part, $file['name']), [])) {
                $status['changed'][$file['name']] = $part;
            }
        }

        return $status;
    }

    /**
     * What an embedded file says, ignoring its name line, spacing, blank lines and set prefixes on
     * the files it refers to.
     *
     * @param ModelFile $file
     * @param array<string, string> $libraryNames Library names keyed by the keys of embedded names
     */
    protected function contentOf(array $file, array $libraryNames): string
    {
        $lines = array_slice($file['lines'], 1);
        if ($file['kind'] === 'data') {
            return implode('', array_map(fn (string $line): string => preg_replace('~^\h*0\h+!:\h*~', '', trim($line)), $lines));
        }

        return collect($this->renameReferences($lines, $libraryNames))
            ->map(fn (string $line): string => preg_replace('~\h+~', ' ', trim($line)))
            ->filter(fn (string $line): bool => $line !== '')
            ->implode("\n");
    }

    /**
     * A Parts Tracker part as an embedded file with the given name.
     *
     * @return ModelFile
     */
    protected function trackerFile(Part $part, string $name): array
    {
        return $part->isTexmap()
            ? ['name' => $name, 'lines' => ["0 !DATA {$name}", ...array_slice(explode("\n", rtrim($part->get(false, true))), 1)], 'kind' => 'data']
            : ['name' => $name, 'lines' => ["0 FILE {$name}", ...explode("\n", rtrim(ImprovedParser::unixLineEndings($part->get(false))))], 'kind' => 'library'];
    }

    /**
     * Removes the embedded files the library has as official parts and points references to them
     * at the official parts.
     *
     * @param list<ModelFile> $files
     * @param array<string, string> $official Official names keyed by the embedded name
     * @return array{0: list<ModelFile>, 1: array<string, string>}
     */
    protected function removeOfficialParts(array $files, array $official): array
    {
        if ($official === []) {
            return [$files, []];
        }

        $names = collect($official)->mapWithKeys(fn (string $new, string $old): array => [$this->key($old) => $new])->all();
        $files = collect($files)
            ->reject(fn (array $file): bool => array_key_exists($file['name'], $official))
            ->map(fn (array $file): array => $file['kind'] === 'data' ? $file : [...$file, 'lines' => $this->renameReferences($file['lines'], $names)])
            ->values()
            ->all();

        return [$files, $official];
    }

    /**
     * Replaces the embedded files the Parts Tracker has changed with its version, keeping their names.
     *
     * @param list<ModelFile> $files
     * @param array<string, Part> $changed Tracker parts keyed by the embedded name
     * @return array{0: list<ModelFile>, 1: list<string>}
     */
    protected function updateChangedParts(array $files, array $changed): array
    {
        $files = array_map(
            fn (array $file): array => isset($changed[$file['name']]) && $file['kind'] !== 'model'
                ? $this->trackerFile($changed[$file['name']], $file['name'])
                : $file,
            $files,
        );

        return [$files, array_keys($changed)];
    }

    /**
     * File names compare without case and with either path separator, as LDraw programs do.
     */
    protected function key(string $name): string
    {
        return Str::of($name)->trim()->lower()->replace('\\', '/')->toString();
    }
}
