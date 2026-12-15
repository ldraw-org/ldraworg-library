<x-slot:title>{{ is_null($document) ? 'New Document' : 'Edit Document: ' . $document->title }}</x-slot>
<div class="space-y-4" x-data="{ tab: 'edit' }">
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
    <x-filament::tabs>
        <x-filament::tabs.item alpine-active="tab === 'edit'" x-on:click="tab = 'edit'" :icon="\App\Enums\LibraryIcon::FileDocumentOutline->value">
            Edit
        </x-filament::tabs.item>
        <x-filament::tabs.item alpine-active="tab === 'preview'" x-on:click="tab = 'preview'" :icon="\App\Enums\LibraryIcon::Preview->value">
            Preview
        </x-filament::tabs.item>
    </x-filament::tabs>
    <div>
        <div x-show="tab === 'edit'" class="space-y-6">
            <form wire:submit="save" class="space-y-4">
                {{ $this->form }}

                <x-filament::button type="submit">
                    <x-filament::loading-indicator wire:loading wire:target="save" class="h-5 w-5" />
                    Save
                </x-filament::button>
            </form>
            @if (!is_null($document))
                <div class="space-y-2">
                    <div class="text-lg font-bold">History</div>
                    <ul class="divide-y divide-gray-200 rounded-lg border border-gray-200 bg-white">
                        @foreach ($this->revisions as $revision)
                            <li wire:key="revision-{{ $revision->id }}" @class(['flex items-center justify-between gap-2 p-2', 'bg-amber-50' => $revision->id === $viewingRevisionId])>
                                <div class="min-w-0">
                                    <div class="text-sm">
                                        {{ $revision->created_at?->format('Y-m-d H:i') }} &middot; {{ $revision->user?->name ?? 'Unknown' }}
                                    </div>
                                    @if (filled($revision->note))
                                        <div class="text-sm text-gray-600 break-words">{{ $revision->note }}</div>
                                    @endif
                                </div>
                                <x-filament::button size="xs" color="gray" wire:click="viewRevision({{ $revision->id }})" x-on:click="tab = 'preview'">
                                    View
                                </x-filament::button>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </div>
        <div x-show="tab === 'preview'" x-cloak class="rounded-lg border border-gray-200 bg-white p-4 space-y-6">
            @if (!is_null($viewingRevision))
                <div class="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-amber-50 p-2">
                    <div class="text-sm">
                        Viewing the revision from <strong>{{ $viewingRevision->created_at?->format('Y-m-d H:i') }}</strong>
                        by {{ $viewingRevision->user?->name ?? 'Unknown' }}
                    </div>
                    <div class="flex gap-2">
                        <x-filament::button size="xs" wire:click="restoreRevision" x-on:click="tab = 'edit'">Restore</x-filament::button>
                        <x-filament::button size="xs" color="gray" wire:click="closeRevision">Back to current</x-filament::button>
                    </div>
                </div>
            @endif
            @if ($preview->type == \App\Enums\DocumentType::Link)
                <p>
                    This document links to:
                    <a class="underline decoration-dotted hover:decoration-solid break-all" href="{{ $preview->content }}" target="_blank">{{ $preview->content }}</a>
                </p>
            @else
                @if ($missingImages !== [])
                    <x-message compact icon type="warning">
                        <x-slot:header>
                            These images are not uploaded yet
                        </x-slot:header>
                        <ul>
                            @foreach ($missingImages as $fileName)
                                <li wire:key="missing-image-{{ $loop->iteration }}">{{ $fileName }}</li>
                            @endforeach
                        </ul>
                    </x-message>
                @endif
                <h1 class="py-2 font-bold text-4xl">{{ $preview->title . ($preview->draft ? ' (Draft)' : '') }}</h1>
                <x-document.body :document="$preview" :content="$previewContent" />
            @endif
        </div>
    </div>
    <x-filament-actions::modals />
</div>
