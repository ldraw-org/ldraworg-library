<?php

namespace App\Http\Resources;

use App\Enums\DocumentType;
use App\Services\Markdown\MarkdownService;
use Illuminate\Http\Request;

/**
 * A document with its content: the Markdown source and the HTML the library renders from it, with
 * links and images made absolute so the HTML can be shown on another site.
 *
 * @mixin \App\Models\Document\Document
 */
class DocumentResource extends DocumentSummaryResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $markdown = app(MarkdownService::class);
        $images = array_map(url(...), $this->imageUrls());
        $body = $this->type === DocumentType::Markdown
            ? $markdown->parse($this->content, true, $images, absoluteUrls: true)
            : null;
        $revisionHistory = filled($this->revision_history)
            ? $markdown->parse($this->revision_history, absoluteUrls: true)->content->toHtml()
            : null;

        return [
            ...parent::toArray($request),
            'category' => [
                'slug' => $this->category->slug,
                'title' => $this->category->title,
            ],
            'content' => $body ? $this->content : null,
            'html' => $body?->content->toHtml(),
            'toc' => filled($body?->toc->toHtml()) ? $body->toc->toHtml() : null,
            'revision_history' => $this->revision_history ?: null,
            'revision_history_html' => $revisionHistory,
            'images' => (object) $images,
        ];
    }
}
