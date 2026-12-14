<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\DocumentResource;
use App\Models\Document\Document;
use App\Models\Document\DocumentCategory;
use Illuminate\Support\Facades\Gate;

class DocumentShowController extends Controller
{
    /**
     * A document with its content, as a visitor who is not signed in may read it; any other is not found.
     */
    public function __invoke(DocumentCategory $document_category, Document $document): DocumentResource
    {
        abort_unless(Gate::forUser(null)->allows('view', $document), 404);

        return new DocumentResource($document->load('maintainer'));
    }
}
