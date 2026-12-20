<?php

namespace App\Livewire\Dashboard\Admin\Pages;

use Filament\Actions\EditAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\CreateAction;
use App\Filament\Traits\HasDocumentCategoryFormFields;
use App\Livewire\Dashboard\BasicResourceManagePage;
use App\Models\Document\DocumentCategory;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table as Table;

class DocumentCategoryManagePage extends BasicResourceManagePage
{
    use HasDocumentCategoryFormFields;

    public string $title = "Manage Document Categories";
    protected string $menu = 'admin';

    protected function authorizeAccess(): void
    {
        $this->authorize('manage', DocumentCategory::class);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(DocumentCategory::query()->withCount('documents'))
            ->defaultSort('order')
            ->reorderable('order')
            ->columns([
                TextColumn::make('title')
                    ->sortable()
                    ->searchable(),
            ])
            ->recordActions([
                EditAction::make()
                    ->schema($this->documentCategoryFields()),
                DeleteAction::make()
                    ->visible(fn (DocumentCategory $c): bool => $c->documents_count === 0)
            ])
            ->headerActions([
                CreateAction::make()
                    ->schema($this->documentCategoryFields())
                    ->mutateDataUsing(function (array $data): array {
                        $data['order'] = DocumentCategory::nextOrder();
                        return $data;
                    })
            ]);
    }

}
