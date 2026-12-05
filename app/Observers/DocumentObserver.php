<?php

namespace App\Observers;

use App\Models\Document\Document;
use Illuminate\Support\Str;

class DocumentObserver
{
    /**
     * The slug is set once from the title so renaming never changes the URL; edit the slug to move it.
     */
    public function creating(Document $document): void
    {
        if (blank($document->slug)) {
            $document->slug = Str::slug($document->title);
        }
    }
}
