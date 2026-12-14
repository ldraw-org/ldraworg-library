<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\DocumentCategoryResource;
use App\Models\Document\DocumentCategory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class DocumentIndexController extends Controller
{
    /**
     * The categories that have publicly visible documents, with those documents, in their display order.
     */
    public function __invoke(): AnonymousResourceCollection
    {
        $categories = DocumentCategory::query()
            ->whereHas('documents', fn (Builder $query) => $query->publiclyVisible())
            ->with(['documents' => fn (HasMany $query) => $query->publiclyVisible()->ordered()->with('maintainer')])
            ->ordered()
            ->get();

        return DocumentCategoryResource::collection($categories);
    }
}
