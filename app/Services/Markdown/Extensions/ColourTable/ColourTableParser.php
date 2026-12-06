<?php

namespace App\Services\Markdown\Extensions\ColourTable;

use App\Services\Markdown\Extensions\TagBlockStartParser;
use League\CommonMark\Node\Block\AbstractBlock;

class ColourTableParser extends TagBlockStartParser
{
    protected function tagName(): string
    {
        return 'colours';
    }

    protected function createBlock(): AbstractBlock
    {
        return new ColourTable();
    }
}
