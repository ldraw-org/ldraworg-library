<?php

namespace App\Services\LDConfig;

use App\Services\LDConfig\Enums\AltEdgeRule;
use App\Services\Parser\ParsedPartCollection;

/**
 * Builds LDCfgalt.ldr from LDConfig.ldr: the same header and colours, with LDCfgalt's notes in place of LDConfig's
 * and each edge worked out by AltEdgeRule, unless an approved exception gives it.
 */
class LDCfgaltGenerator
{
    public const string DEFINITIONS_LINE = '~^0\h+//\h+Colour definitions\h*$~u';

    /**
     * @var list<string>
     */
    protected const array NOTES = [
        '0 // * All of the colour values are the same as in ldconfig.ldr.',
        '0 // * All of the edge colours, that are coloured in ldconfig.ldr, are the same.',
        '0 // * Edge colours for Solid were calculated the following way:',
        '0 //   If the lightness value L in the HSL colours system was above 25%, the edge value was',
        '0 //   lowered by 10 percentage points. If the value was below 25%, the value was raised by',
        '0 //   10 percentage points.',
        '0 // * Edge colours for Pearl were lowered by 10 percentage points.',
        '0 // * Edge colours for Metallic were raised by 10 percentage points.',
        '0 // * Edge colours for Rubber, except transparent, were lowered by 20 percentage points.',
        '0 // * Edge colours for Fabric were lowered by 10 percentage points.',
        '0 // * Edge colours for Fluorescent Paint were raised by 10 percentage points.',
        '0 // * Edge colours for Modulex were lowered by 10 percentage points, except for foil colours.',
        '0 // * Edge colours for Modulex foil are #808080 if the perceived brightness (Rec. 709 luma)',
        '0 //   of the colour is below 50%, otherwise #C0C0C0.',
        '0 // * Edge colours for Internal Common Material are the same, or if changed, raised by 10 percentage points.',
    ];

    /**
     * @param array<int, string> $overrides approved edges keyed by colour code
     */
    public function generate(string $ldconfig, array $overrides = []): string
    {
        $eol = str_contains($ldconfig, "\r\n") ? "\r\n" : "\n";
        $lines = preg_split('~\r?\n~', $ldconfig);

        $headerEnd = $this->firstIndex($lines, fn (string $line): bool => trim($line) === '') ?? count($lines);
        $definitions = $this->firstIndex($lines, fn (string $line): bool => preg_match(self::DEFINITIONS_LINE, trim($line)) === 1) ?? $headerEnd;

        $header = array_map(
            fn (string $line): string => preg_replace('~^(0\h+Name:\h+)LDConfig\.ldr~u', '${1}LDCfgalt.ldr', $line),
            array_slice($lines, 0, $headerEnd)
        );
        $body = [];
        foreach (array_slice($lines, $definitions) as $line) {
            $colour = $this->colour($line);
            $body[] = is_null($colour)
                ? $line
                : preg_replace('~(\hEDGE\h+)\S+~u', '${1}' . $this->edge($colour, $overrides), $line, 1);
        }

        return implode($eol, [...$header, '', ...self::NOTES, '', '', ...$body]);
    }

    /**
     * Each line is parsed on its own, as the parser's line numbers drift from the text's once it squeezes blank lines.
     *
     * @return ?array<string, mixed>
     */
    protected function colour(string $line): ?array
    {
        if (! str_contains($line, '!COLOUR')) {
            return null;
        }
        $colour = new ParsedPartCollection($line)->first();

        return ($colour['meta'] ?? null) === 'colour' && $colour['invalid'] === false ? $colour : null;
    }

    /**
     * @param array<string, mixed> $colour a !COLOUR line as ImprovedParser parses it
     * @param array<int, string> $overrides approved edges keyed by colour code
     */
    public function edge(array $colour, array $overrides = []): string
    {
        return $overrides[(int) $colour['code']] ?? AltEdgeRule::for($colour)->edge($colour['value'], $colour['edge']);
    }

    /**
     * @param list<string> $lines
     * @param callable(string): bool $matches
     */
    protected function firstIndex(array $lines, callable $matches): ?int
    {
        foreach ($lines as $index => $line) {
            if ($matches($line)) {
                return $index;
            }
        }

        return null;
    }
}
