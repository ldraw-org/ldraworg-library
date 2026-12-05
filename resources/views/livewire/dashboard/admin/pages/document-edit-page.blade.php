<x-slot:title>{{ is_null($document) ? 'New Document' : 'Edit Document: ' . $document->title }}</x-slot>
<div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <x-page-title>{{ is_null($document) ? 'New Document' : 'Edit Document: ' . $document->title }}</x-page-title>
        <div class="flex gap-2">
            <x-filament::button tag="a" color="gray" :href="route('admin.documents.index')">
                Back to Documents
            </x-filament::button>
            @if (!is_null($document))
                <x-filament::button tag="a" color="gray" :href="route('documentation.show', [$document->category, $document])" target="_blank">
                    View Document
                </x-filament::button>
            @endif
        </div>
    </div>
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 items-start">
        <form wire:submit="save" class="space-y-4">
            {{ $this->form }}

            <x-filament::button type="submit">
                <x-filament::loading-indicator wire:loading wire:target="save" class="h-5 w-5" />
                Save
            </x-filament::button>
        </form>
        <div class="lg:sticky lg:top-4 lg:max-h-[calc(100vh-2rem)] overflow-y-auto rounded-lg border border-gray-200 bg-white p-4 space-y-6">
            <div class="text-sm font-bold uppercase text-gray-500">Preview</div>
            @if ($preview->type == \App\Enums\DocumentType::Link)
                <p>
                    This document links to:
                    <a class="underline decoration-dotted hover:decoration-solid break-all" href="{{ $preview->content }}" target="_blank">{{ $preview->content }}</a>
                </p>
            @else
                <h1 class="py-2 font-bold text-4xl">{{ $preview->title . ($preview->draft ? ' (Draft)' : '') }}</h1>
                <x-document.body :document="$preview" :content="$previewContent" />
            @endif
        </div>
    </div>
</div>
