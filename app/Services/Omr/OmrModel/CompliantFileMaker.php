<?php

namespace App\Services\Omr\OmrModel;

use App\Enums\License;
use App\Models\Omr\Set;
use App\Models\Part\Part;
use App\Services\Parser\ImprovedParser;
use App\Services\Parser\ParsedPartCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Rewrites an LDraw model as an MPD that follows the Official Model Repository specification:
 * the MPD and its files are named after the set, every model file gets the standard OMR header,
 * and unofficial parts are embedded under set-prefixed names.
 *
 * @phpstan-type ModelFile array{name: string, lines: list<string>, kind: 'model'|'part'|'data'}
 * @phpstan-type Details array{set_number: string, set_name: string, sub_model_name?: ?string, theme?: ?string, author_name: string, author_username?: ?string, embed_unofficial?: bool}
 */
class CompliantFileMaker
{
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
     * Values for the form, read from the file and the set it names.
     *
     * @return array{set_number: ?string, set_name: ?string, theme: ?string, author_name: ?string, author_username: ?string}
     */
    public function detailsFromFile(string $contents, string $filename): array
    {
        $files = $this->splitFiles($contents, $filename);
        $checker = app(UploadChecker::class);
        $setNumber = $checker->setNumber($filename) ?? $checker->setNumber($files[0]['name'] ?? '');
        $set = is_null($setNumber) ? null : Set::firstWhere('number', $setNumber);
        $author = (new ParsedPartCollection(implode("\n", $files[0]['lines'] ?? [])))->author();
        preg_match('~^\h*0\h+!THEME\h+(.+?)\h*$~mi', $contents, $theme);

        return [
            'set_number' => is_null($setNumber) ? null : $this->omrSetNumber($setNumber),
            'set_name' => $set?->name,
            'theme' => $theme[1] ?? $set?->theme?->name,
            'author_name' => $author['realname'] ?? null,
            'author_username' => $author['username'] ?? null,
        ];
    }

    /**
     * @param Details $details
     * @return array{filename: string, contents: string, renamed: array<string, string>, embedded: list<string>, warnings: list<string>}
     */
    public function make(string $contents, string $filename, array $details): array
    {
        $setNumber = $this->omrSetNumber($details['set_number']);
        $files = $this->splitFiles($contents, $filename);
        $warnings = [];
        $mainAuthor = $this->authorText($files[0]['lines'] ?? []);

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
            $lines = $this->renameReferences($file['lines'], $names);
            if ($file['kind'] === 'model') {
                $mirrored = $this->mirroredPartCount($lines, $submodels);
                if ($mirrored > 0) {
                    $warnings[] = "{$names[$this->key($file['name'])]} has {$mirrored} mirrored " . Str::plural('part', $mirrored) . ', mirroring is strongly discouraged';
                }
                $lines = $this->modelFile($lines, $names[$this->key($file['name'])], $setNumber, $details, $mainAuthor);
            } elseif ($file['kind'] === 'part') {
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
            'filename' => $this->mpdFilename($setNumber, $details['set_name'], $details['sub_model_name'] ?? null),
            'contents' => ImprovedParser::dosLineEndings(implode("\n\n", $output) . "\n"),
            'renamed' => $renamed,
            'embedded' => array_map(fn (array $file): string => $file['name'], $embedded),
            'warnings' => $warnings,
        ];
    }

    /**
     * The set number as the OMR writes it: the first set with a number has no "-1" qualifier.
     */
    public function omrSetNumber(string $number): string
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
     * Unofficial parts referenced but not in the file, with their unofficial subfiles, and warnings
     * for the parts that are not embedded.
     *
     * @param list<ModelFile> $files
     * @return array{0: list<ModelFile>, 1: list<string>}
     */
    protected function libraryParts(array $files, bool $embed): array
    {
        $inFile = collect($files)->map(fn (array $file): string => $this->key($file['name']));
        $referenced = collect($files)
            ->flatMap(fn (array $file): array => $this->references($file['lines']))
            ->map(fn (string $name): string => $this->key($name))
            ->unique()
            ->diff($inFile)
            ->values();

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
            ->reject(fn (Part $part): bool => $inFile->contains($this->key($part->meta_name)))
            ->map(fn (Part $part): array => $part->isTexmap()
                ? [
                    'name' => basename($part->filename),
                    'lines' => explode("\n", rtrim($part->get(false, true))),
                    'kind' => 'data',
                ]
                : [
                    'name' => $part->meta_name,
                    'lines' => ["0 FILE {$part->meta_name}", ...explode("\n", rtrim(ImprovedParser::unixLineEndings($part->get(false))))],
                    'kind' => 'part',
                ])
            ->values()
            ->all();

        return [$embedded, $warnings];
    }

    /**
     * New names keyed by the old name's key. Data files keep their names.
     *
     * @param list<ModelFile> $files
     * @return array<string, string>
     */
    protected function newNames(array $files, string $setNumber): array
    {
        $names = [];
        $used = [];
        foreach ($files as $file) {
            if ($file['kind'] === 'data') {
                continue;
            }

            if ($file['kind'] === 'part') {
                $new = Str::startsWith($this->key($file['name']), Str::lower("{$setNumber} - "))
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
     * @param list<string> $lines
     * @param array<string, string> $names
     * @return list<string>
     */
    protected function renameReferences(array $lines, array $names): array
    {
        return array_map(
            fn (string $line): string => preg_replace_callback(
                '~^(\h*1(?:\h+\S+){13}\h+)(.+?)$~',
                fn (array $match): string => $match[1] . ($names[$this->key($match[2])] ?? $match[2]),
                $line,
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
     * A model file with the standard OMR header in place of its old one. Keywords and history are kept,
     * as are the author, a library license and "Model" status when the file has them.
     *
     * @param list<string> $lines The file's lines, starting with its 0 FILE line
     * @param Details $details
     * @param ?string $mainAuthor The main model's author, which the form's author replaces
     * @return list<string>
     */
    protected function modelFile(array $lines, string $newName, string $setNumber, array $details, ?string $mainAuthor): array
    {
        $body = array_slice($lines, 1);
        $author = null;
        $model = false;
        $license = null;
        $keywords = [];
        $history = [];

        $start = 0;
        foreach ($body as $index => $line) {
            $line = preg_replace('~\h+~', ' ', trim($line));
            $isDescription = $index === $start && $this->isDescription($line);
            if ($line !== '' && ! $isDescription && ! preg_match(self::HEADER_LINE, $line)) {
                break;
            }
            $start = $line === '' && $index === $start ? $index + 1 : $start;

            if (preg_match('~^0 Author:~i', $line)) {
                $author ??= $this->authorText([$line]);
            } elseif (preg_match('~^0 !LDRAW_ORG (.*)$~i', $line, $match)) {
                $model = trim($match[1]) === 'Model';
            } elseif (preg_match('~^0 !LICENSE (.*)$~', $line, $match)) {
                $license ??= License::tryFromText($match[1]);
            } elseif (preg_match('~^0 !KEYWORDS ~', $line)) {
                $keywords[] = $line;
            } elseif (preg_match('~^0 !HISTORY ~', $line)) {
                $history[] = $line;
            }
            unset($body[$index]);
        }

        if (is_null($author) || $author === $mainAuthor) {
            $author = trim($details['author_name'] . (filled($details['author_username'] ?? null) ? " [{$details['author_username']}]" : ''));
        }
        $theme = trim($details['theme'] ?? '');

        $header = [
            "0 FILE {$newName}",
            '0 ' . Str::chopStart(Str::chopEnd($newName, '.ldr'), "{$setNumber} - "),
            "0 Name: {$newName}",
            "0 Author: {$author}",
            '0 !LDRAW_ORG ' . ($model ? 'Model' : 'Unofficial_Model'),
            ($license ?? License::CC_BY_4)->ldrawString(),
        ];
        $meta = [...($theme === '' ? [] : ["0 !THEME {$theme}"]), ...$keywords];
        foreach ([$meta, $history] as $section) {
            if ($section !== []) {
                $header = [...$header, '', ...$section];
            }
        }

        $body = array_values($body);
        while ($body !== [] && $body[0] === '') {
            array_shift($body);
        }

        return $body === [] ? $header : [...$header, '', ...$body];
    }

    /**
     * The text of the first Author line.
     *
     * @param list<string> $lines
     */
    protected function authorText(array $lines): ?string
    {
        foreach ($lines as $line) {
            if (preg_match('~^\h*0\h+Author:\h*(.*?)\h*$~i', $line, $match)) {
                return $match[1] === '' ? null : preg_replace('~\h+~', ' ', $match[1]);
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
    protected function references(array $lines): array
    {
        return collect($lines)
            ->map(fn (string $line): ?string => preg_match('~^\h*1(?:\h+\S+){13}\h+(.+?)$~', $line, $match) ? $match[1] : null)
            ->filter()
            ->values()
            ->all();
    }

    protected function mpdFilename(string $setNumber, string $setName, ?string $subModelName): string
    {
        $name = "{$setNumber} - {$setName}" . (filled($subModelName) ? " - {$subModelName}" : '');

        return trim(str_replace(['/', '\\', ':', '*', '?', '"', '<', '>', '|'], '', $name)) . '.mpd';
    }

    /**
     * File names compare without case and with either path separator, as LDraw programs do.
     */
    protected function key(string $name): string
    {
        return Str::of($name)->trim()->lower()->replace('\\', '/')->toString();
    }
}
