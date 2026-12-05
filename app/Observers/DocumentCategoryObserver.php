<?php

namespace App\Observers;

use App\Models\Document\DocumentCategory;
use Illuminate\Support\Str;

class DocumentCategoryObserver
{
    /**
     * The slug is set once from the title so renaming never changes the URL; edit the slug to move it.
     */
    public function creating(DocumentCategory $category): void
    {
        if (blank($category->slug)) {
            $category->slug = Str::slug($category->title);
        }
    }
}
