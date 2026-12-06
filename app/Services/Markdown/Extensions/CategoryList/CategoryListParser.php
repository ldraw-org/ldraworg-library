<?php

namespace App\Services\Markdown\Extensions\CategoryList;

use App\Services\Markdown\Extensions\TagBlockStartParser;
use League\CommonMark\Node\Block\AbstractBlock;

class CategoryListParser extends TagBlockStartParser
{
    protected function tagName(): string
    {
        return 'categories';
    }

    protected function createBlock(): AbstractBlock
    {
        return new CategoryList();
    }
}
