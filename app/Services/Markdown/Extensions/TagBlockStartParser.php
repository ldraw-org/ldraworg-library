<?php

namespace App\Services\Markdown\Extensions;

use League\CommonMark\Node\Block\AbstractBlock;
use League\CommonMark\Parser\Block\BlockStart;
use League\CommonMark\Parser\Block\BlockStartParserInterface;
use League\CommonMark\Parser\Cursor;
use League\CommonMark\Parser\MarkdownParserStateInterface;

/**
 * Starts a custom tag block written as `{{ name }}` on a line of its own.
 */
abstract class TagBlockStartParser implements BlockStartParserInterface
{
    /**
     * The name written between the braces.
     */
    abstract protected function tagName(): string;

    abstract protected function createBlock(): AbstractBlock;

    public function tryStart(Cursor $cursor, MarkdownParserStateInterface $parserState): ?BlockStart
    {
        if ($cursor->isIndented()) {
            return BlockStart::none();
        }

        $pattern = '/^\{\{\s*' . preg_quote($this->tagName(), '/') . '\s*\}\}\s*$/';
        if (preg_match($pattern, $cursor->getRemainder()) !== 1) {
            return BlockStart::none();
        }

        $cursor->advanceToEnd();

        return BlockStart::of(new TagBlockParser($this->createBlock()))->at($cursor);
    }
}
