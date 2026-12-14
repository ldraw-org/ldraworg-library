<?php

namespace App\Http\Resources;

use App\Enums\DocumentType;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\Document\Document
 */
class DocumentSummaryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'slug' => $this->slug,
            'title' => $this->title,
            'type' => $this->type,
            'draft' => $this->draft,
            'maintainer' => ($this->maintainer?->isUnmaintained() ?? true) ? null : $this->maintainer->name,
            'link_url' => $this->type === DocumentType::Link ? $this->content : null,
            'url' => route('documentation.show', [$this->category, $this]),
            'api_url' => route('api.documents.show', [$this->category, $this]),
            'updated_at' => $this->updated_at,
        ];
    }
}
