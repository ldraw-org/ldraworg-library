<?php

namespace App\Services\Markdown;

use Illuminate\Support\HtmlString;

class MarkdownDocument
{
    /**
     * @param array<int, string> $missingImages Image file names the content uses that have no uploaded image
     */
    public function __construct(
        public readonly HtmlString $content,
        public readonly HtmlString $toc,
        public readonly array $missingImages = [],
    ) {
    }
}
