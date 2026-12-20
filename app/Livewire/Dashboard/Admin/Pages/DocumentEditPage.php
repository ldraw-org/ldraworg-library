<?php

namespace App\Livewire\Dashboard\Admin\Pages;

use App\Enums\DocumentType;
use App\Filament\Traits\HasDocumentCategoryFormFields;
use App\Models\Document\Document;
use App\Models\Document\DocumentCategory;
use App\Models\Document\DocumentMaintainer;
use App\Models\Document\DocumentRevision;
use App\Services\Markdown\MarkdownService;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Unique;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class DocumentEditPage extends Component implements HasActions, HasSchemas
{
    use HasDocumentCategoryFormFields;
    use InteractsWithActions;
    use InteractsWithSchemas;

    public ?Document $document = null;

    public ?array $data = [];

    public ?int $viewingRevisionId = null;

    public function mount(?Document $document = null): void
    {
        $this->authorize('manage', Document::class);
        $this->document = $document?->exists ? $document : null;
        $this->form->fill($this->document?->attributesToArray());
    }

    /**
     * Checks again on every update, so a page left open stops working once the permission is taken away.
     */
    public function hydrate(): void
    {
        $this->authorize('manage', Document::class);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('title')
                    ->string()
                    ->required()
                    ->live(onBlur: true)
                    ->afterStateUpdated(function (Set $set, ?string $state): void {
                        if (is_null($this->document)) {
                            $set('slug', Str::slug($state ?? ''));
                        }
                    }),
                TextInput::make('slug')
                    ->label('URL slug')
                    ->helperText(fn (): ?string => is_null($this->document) ? null : 'Changing the slug changes the document\'s URL and breaks existing links.')
                    ->required()
                    ->alphaDash()
                    ->unique(
                        ignoreRecord: true,
                        modifyRuleUsing: fn (Unique $rule, Get $get): Unique => $rule->where('document_category_id', $get('document_category_id')),
                    )
                    ->validationMessages(['unique' => 'Another document in this category already uses this slug.']),
                Select::make('type')
                    ->options(DocumentType::options())
                    ->selectablePlaceholder(false)
                    ->default(DocumentType::Markdown->value)
                    ->required()
                    ->live(),
                Select::make('document_category_id')
                    ->label('Category')
                    ->relationship(name: 'category', titleAttribute: 'title')
                    ->createOptionForm($this->documentCategoryFields())
                    ->createOptionAction(fn (Action $action): Action => $action
                        ->visible(fn (): bool => Auth::user()?->can('manage', DocumentCategory::class) ?? false))
                    ->required()
                    ->createOptionUsing(function (array $data): int {
                        $data['order'] = DocumentCategory::nextOrder();
                        return DocumentCategory::create($data)->getKey();
                    }),
                Section::make([
                    Toggle::make('published'),
                    Toggle::make('restricted'),
                    Toggle::make('draft')
                        ->live()
                        ->hidden(fn (Get $get): bool => $this->isLink($get)),
                    Toggle::make('show_toc')
                        ->label('Table of contents')
                        ->default(true)
                        ->hidden(fn (Get $get): bool => $this->isLink($get)),
                ])->columns(fn (Get $get): int => $this->isLink($get) ? 2 : 4),
                Select::make('document_maintainer_id')
                    ->label('Maintainer')
                    ->relationship(
                        name: 'maintainer',
                        titleAttribute: 'name',
                        modifyQueryUsing: fn (Builder $query): Builder => $query->orderBy('name'),
                    )
                    ->helperText('Choose ' . DocumentMaintainer::UNMAINTAINED . ' for documents nobody formally curates.')
                    ->createOptionForm([
                        TextInput::make('name')
                            ->string()
                            ->required()
                            ->maxLength(255)
                            ->unique(DocumentMaintainer::class),
                    ])
                    ->live()
                    ->hidden(fn (Get $get): bool => $this->isLink($get))
                    ->required(fn (Get $get): bool => !$this->isLink($get)),
                Textarea::make('revision_history')
                    ->string()
                    ->rows(4)
                    ->live(debounce: 750)
                    ->hidden(fn (Get $get): bool => $this->isLink($get)),
                Textarea::make('content')
                    ->rows(25)
                    ->extraInputAttributes(['class' => 'font-mono'])
                    ->required()
                    ->live(debounce: 750)
                    ->hintAction($this->convertHtmlAction())
                    ->hidden(fn (Get $get): bool => $this->isLink($get)),
                SpatieMediaLibraryFileUpload::make('images')
                    ->collection('images')
                    ->multiple()
                    ->acceptedFileTypes(['image/png', 'image/jpeg', 'image/gif', 'image/webp'])
                    ->saveUploadedFileUsing(fn (TemporaryUploadedFile $file, Document $record): string => $record->addImage($file->getRealPath(), $file->getClientOriginalName())->uuid)
                    ->helperText('Images are stored as optimized PNGs. Use one in the content by its name with a .png extension, e.g. ![Quad winding](quad.png) for quad.jpg. Uploading a file with the same name replaces the image when the document is saved.')
                    ->hidden(fn (Get $get): bool => $this->isLink($get)),
                TextInput::make('content')
                    ->label('Link URL')
                    ->rules(['url:http,https'])
                    ->required()
                    ->live(onBlur: true)
                    ->hidden(fn (Get $get): bool => !$this->isLink($get)),
                TextInput::make('revision_note')
                    ->label('Change note')
                    ->helperText('Optional. Saved with this change in the document history.')
                    ->string()
                    ->maxLength(255)
                    ->dehydrated(false),
            ])
            ->model($this->document ?? Document::class)
            ->statePath('data');
    }

    /**
     * Converts HTML pasted from the old CMS to Markdown in the form; nothing changes until the form is saved.
     */
    protected function convertHtmlAction(): Action
    {
        return Action::make('convertHtml')
            ->label('Convert HTML to Markdown')
            ->visible(fn (Get $get): bool => app(MarkdownService::class)->containsHtml($get('content') ?? ''))
            ->requiresConfirmation()
            ->modalDescription('The whole content is read as HTML, so any Markdown already in it is escaped. Tables with merged cells are kept as HTML. Nothing is saved until you save the document.')
            ->action(function (Get $get, Set $set, MarkdownService $markdownService): void {
                $this->authorize('manage', Document::class);
                $set('content', $markdownService->convertHtml($get('content') ?? ''));
                if (blank($get('revision_note'))) {
                    $set('revision_note', 'Converted from HTML');
                }
            });
    }

    protected function isLink(Get $get): bool
    {
        return $get('type') == DocumentType::Link->value;
    }

    public function save(): void
    {
        $this->authorize('manage', Document::class);
        $data = $this->form->getState();
        $note = filled($this->data['revision_note'] ?? null) ? $this->data['revision_note'] : null;

        if (!is_null($this->document)) {
            $this->document->fill($data);
            $this->document->revisionNote = $note;
            $this->document->save();
            $this->saveImages($this->document);
            if (!$this->document->wasChanged(DocumentRevision::SNAPSHOT_ATTRIBUTES) && !is_null($note)) {
                Notification::make()
                    ->title('Document saved without a history entry')
                    ->body('The content did not change, so the change note was not recorded.')
                    ->warning()
                    ->send();
                return;
            }
            $this->data['revision_note'] = null;
            unset($this->revisions);
            Notification::make()
                ->title('Document saved')
                ->success()
                ->send();
            return;
        }

        $document = new Document([...$data, 'order' => Document::nextOrder()]);
        $document->revisionNote = $note;
        $document->save();
        $this->form->model($document);
        $this->saveImages($document);
        Notification::make()
            ->title('Document created')
            ->success()
            ->send();
        $this->redirectRoute('admin.documents.edit', $document);
    }

    /**
     * Stores uploaded images, drops the ones a same-named upload replaced and reloads the upload field.
     */
    protected function saveImages(Document $document): void
    {
        $this->form->saveRelationships();
        $document->removeReplacedImages();
        $this->form->loadStateFromRelationships(shouldHydrate: true);
    }

    /**
     * Revision list for the history panel, without the snapshot text.
     *
     * @return Collection<int, DocumentRevision>
     */
    #[Computed]
    public function revisions(): Collection
    {
        return $this->document?->revisions()
            ->select(['id', 'document_id', 'user_id', 'note', 'created_at'])
            ->with('user')
            ->get() ?? new Collection();
    }

    public function viewRevision(int $revisionId): void
    {
        $this->authorize('manage', Document::class);
        $this->viewingRevisionId = $this->findRevision($revisionId)->id;
    }

    public function closeRevision(): void
    {
        $this->viewingRevisionId = null;
    }

    /**
     * Loads the viewed revision into the form; it is only applied when the form is saved.
     */
    public function restoreRevision(): void
    {
        $this->authorize('manage', Document::class);
        $revision = $this->findRevision($this->viewingRevisionId);

        $this->form->fill([
            ...$this->data,
            ...Arr::only($revision->attributesToArray(), DocumentRevision::SNAPSHOT_ATTRIBUTES),
            'revision_note' => 'Restored revision from ' . $revision->created_at->format('Y-m-d H:i'),
        ]);
        $this->viewingRevisionId = null;

        Notification::make()
            ->title('Revision loaded into the form')
            ->body('Save to restore it.')
            ->info()
            ->send();
    }

    protected function findRevision(?int $revisionId): DocumentRevision
    {
        abort_if(is_null($this->document) || is_null($revisionId), 404);

        return $this->document->revisions()->findOrFail($revisionId);
    }

    /**
     * Builds an unsaved document so the preview matches the published page.
     *
     * @param array<string, mixed> $attributes
     */
    protected function previewDocument(array $attributes): Document
    {
        return (new Document())->forceFill([
            'title' => $attributes['title'] ?? '',
            'type' => $attributes['type'] ?? DocumentType::Markdown->value,
            'document_maintainer_id' => $attributes['document_maintainer_id'] ?? null,
            'revision_history' => $attributes['revision_history'] ?? '',
            'content' => $attributes['content'] ?? '',
            'draft' => (bool) ($this->data['draft'] ?? false),
        ]);
    }

    #[Layout('components.layout.admin')]
    public function render(MarkdownService $markdownService): View
    {
        $viewingRevision = is_null($this->viewingRevisionId) ? null : $this->findRevision($this->viewingRevisionId);
        $preview = $this->previewDocument($viewingRevision?->attributesToArray() ?? $this->data);
        $parsed = $preview->type == DocumentType::Link ? null : $markdownService->parse($preview->content, false, $this->document?->imageUrls() ?? []);

        return view('livewire.dashboard.admin.pages.document-edit-page', [
            'preview' => $preview,
            'previewContent' => $parsed?->content ?? '',
            'missingImages' => $parsed?->missingImages ?? [],
            'viewingRevision' => $viewingRevision,
        ]);
    }
}
