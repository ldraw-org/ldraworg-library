<?php

namespace App\Observers;

use App\Models\Document\Document;
use App\Models\Document\DocumentRevision;
use Illuminate\Support\Facades\Auth;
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

    public function created(Document $document): void
    {
        $this->recordRevision($document);
    }

    public function updated(Document $document): void
    {
        if ($document->wasChanged(DocumentRevision::SNAPSHOT_ATTRIBUTES)) {
            $this->recordRevision($document);
        }
    }

    /**
     * Snapshots the saved content so every change can be viewed and restored later.
     */
    protected function recordRevision(Document $document): void
    {
        $document->revisions()->create([
            ...$document->only(DocumentRevision::SNAPSHOT_ATTRIBUTES),
            'user_id' => Auth::id(),
            'note' => $document->revisionNote,
        ]);
        $document->revisionNote = null;
    }
}
