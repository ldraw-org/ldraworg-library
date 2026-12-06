<?php

namespace App\Services\Markdown;

use League\HTMLToMarkdown\Converter\ConverterInterface;
use League\HTMLToMarkdown\ElementInterface;

/**
 * Drops layout wrapper tags from converted HTML and keeps their content.
 */
class UnwrapTagConverter implements ConverterInterface
{
    protected const array BLOCK_TAGS = ['div', 'section', 'article', 'main', 'header', 'footer', 'center'];

    protected const array INLINE_TAGS = ['span', 'font'];

    public function convert(ElementInterface $element): string
    {
        if (in_array($element->getTagName(), self::INLINE_TAGS, true)) {
            return $element->getValue();
        }

        return trim($element->getValue()) . "\n\n";
    }

    /**
     * @return array<int, string>
     */
    public function getSupportedTags(): array
    {
        return [...self::BLOCK_TAGS, ...self::INLINE_TAGS];
    }
}
