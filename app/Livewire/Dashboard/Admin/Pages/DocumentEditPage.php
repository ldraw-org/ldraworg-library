<?php

namespace App\Livewire\Dashboard\Admin\Pages;

use App\Enums\DocumentType;
use App\Filament\Traits\HasDocumentCategoryFormFields;
use App\Models\Document\Document;
use App\Models\Document\DocumentCategory;
use App\Services\Markdown\MarkdownService;
use Filament\Forms\Components\Select;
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
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Unique;
use Livewire\Attributes\Layout;
use Livewire\Component;

class DocumentEditPage extends Component implements HasSchemas
{
    use HasDocumentCategoryFormFields;
    use InteractsWithSchemas;

    public ?Document $document = null;

    public ?array $data = [];

    public function mount(?Document $document = null): void
    {
        $this->authorize('manage', Document::class);
        $this->document = $document?->exists ? $document : null;
        $this->form->fill($this->document?->attributesToArray() ?? []);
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
                ])->columns(fn (Get $get): int => $this->isLink($get) ? 2 : 3),
                TextInput::make('maintainer')
                    ->string()
                    ->live(onBlur: true)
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
                    ->hidden(fn (Get $get): bool => $this->isLink($get)),
                TextInput::make('content')
                    ->label('Link URL')
                    ->rules(['url:http,https'])
                    ->required()
                    ->live(onBlur: true)
                    ->hidden(fn (Get $get): bool => !$this->isLink($get)),
            ])
            ->model($this->document ?? Document::class)
            ->statePath('data');
    }

    protected function isLink(Get $get): bool
    {
        return $get('type') == DocumentType::Link->value;
    }

    public function save(): void
    {
        $this->authorize('manage', Document::class);
        $data = $this->form->getState();

        if (!is_null($this->document)) {
            $this->document->update($data);
            Notification::make()
                ->title('Document saved')
                ->success()
                ->send();
            return;
        }

        $data['order'] = Document::nextOrder();
        $document = Document::create($data);
        $this->form->model($document)->saveRelationships();
        Notification::make()
            ->title('Document created')
            ->success()
            ->send();
        $this->redirectRoute('admin.documents.edit', $document);
    }

    /**
     * Builds an unsaved document from the current form state so the preview matches the published page.
     */
    protected function previewDocument(): Document
    {
        return (new Document())->forceFill([
            'title' => $this->data['title'] ?? '',
            'type' => $this->data['type'] ?? DocumentType::Markdown->value,
            'maintainer' => $this->data['maintainer'] ?? '',
            'revision_history' => $this->data['revision_history'] ?? '',
            'content' => $this->data['content'] ?? '',
            'draft' => (bool) ($this->data['draft'] ?? false),
        ]);
    }

    #[Layout('components.layout.admin')]
    public function render(MarkdownService $markdownService): View
    {
        $preview = $this->previewDocument();
        $content = $preview->type == DocumentType::Markdown
            ? $markdownService->parse($preview->content)->content
            : $preview->content;

        return view('livewire.dashboard.admin.pages.document-edit-page', [
            'preview' => $preview,
            'previewContent' => $content,
        ]);
    }
}
