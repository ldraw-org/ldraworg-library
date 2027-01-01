<?php

namespace App\Services\Part;

use App\Enums\PartType;
use App\Enums\PartTypeQualifier;
use App\Models\Part\Part;
use App\Models\Part\PartHistory;
use App\Models\Part\PartRelease;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

class GenerateHeader
{
    /**
     * Regenerates the part's header and saves the part.
     *
     * @return bool whether the header changed
     */
    public function updatePartHeader(Part $part): bool
    {
        $part->load(['user', 'history', 'keywords', 'release']);
        $oldHeader = $part->header;
        $part->header = $this->generateHeaderString($part);
        $part->setSearchText();

        return $part->header !== $oldHeader;
    }

    public function generateHeaderString(Part $part): string
    {
        $topBlock = [
            "0 {$part->description}",
            "0 Name: {$part->meta_name}",
            $part->user->toString(),
            $this->getLdrawOrgLine($part->isUnofficial(), $part->type, $part->type_qualifier, $part->release),
            $part->license->ldrawString(),
        ];

        $help = $part->help !== null && count($part->help) > 0 ? '0 !HELP ' . implode("\n0 !HELP ", $part->help) : null;
        $bfc = $this->getBfcLine($part->bfc, $part->isTexmap());


        $catKeyLines = array_filter([
            $part->type->inPartsFolder() ? $part->category->ldrawString() : null,
            $this->getKeywordLines($part->keywords)
        ]);

        $categoryKeywords = implode("\n", $catKeyLines);

        $cmdline = $part->cmdline !== null && $part->cmdline !== '' ? "0 !CMDLINE {$part->cmdline}" : null;
        $preview = $part->preview?->ldrawString();
        $history = $this->getHistoryLines($part->history);

        $header = implode("\n\n", array_filter([
            implode("\n", $topBlock),
            $help,
            $bfc,
            $categoryKeywords,
            $cmdline,
            $preview,
            $history
        ]));

        return trim($header);
    }

    protected function getLdrawOrgLine(
        bool $isUnofficial,
        PartType $partType,
        ?PartTypeQualifier $partTypeQualifier = null,
        ?PartRelease $partRelease = null,
    ): string {
        $ldrawOrgLine = $partType->ldrawString($isUnofficial);
        if ($partTypeQualifier !== null) {
            $ldrawOrgLine  .= " {$partTypeQualifier->value}";
        }
        if ($partRelease !== null) {
            $ldrawOrgLine .= $partRelease->toString();
        }

        return $ldrawOrgLine;
    }

    protected function getBfcLine(?string $bfc, bool $isTexmap): string
    {
        if ($bfc !== null) {
            return "0 BFC CERTIFY {$bfc}";
        }
        if (!$isTexmap) {
            return "0 BFC NOCERTIFY";
        }

        return '';
    }

    protected function getKeywordLines(Collection $keywords): string
    {
        return implode("\n", self::keywordLines($keywords->pluck('keyword')->all()));
    }

    /**
     * !KEYWORDS lines for the keywords, each line at most 80 characters unless a keyword is longer.
     *
     * @param iterable<string> $keywords
     * @return list<string>
     */
    public static function keywordLines(iterable $keywords): array
    {
        $lines = [];
        $currentLineContent = '';
        $prefix = '0 !KEYWORDS ';

        foreach ($keywords as $word) {
            $separator = ($currentLineContent === '') ? '' : ', ';
            $potentialContent = $currentLineContent . $separator . $word;

            if ($currentLineContent !== '' && Str::length($prefix . $potentialContent) > 80) {
                $lines[] = $prefix . $currentLineContent;
                $currentLineContent = $word;
            } else {
                $currentLineContent = $potentialContent;
            }
        }

        if ($currentLineContent !== '') {
            $lines[] = $prefix . $currentLineContent;
        }

        return $lines;
    }

    protected function getHistoryLines(Collection $history): string
    {
        return $history
            ->map(fn (PartHistory $h): string => $h->toString())
            ->implode("\n");

    }
}
