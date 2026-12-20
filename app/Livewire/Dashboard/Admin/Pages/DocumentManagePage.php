<?php

namespace App\Livewire\Dashboard\Admin\Pages;

use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\CreateAction;
use App\Livewire\Dashboard\BasicResourceManagePage;
use App\Models\Document\Document;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table as Table;
use Illuminate\Database\Eloquent\Builder;
use Filament\Tables\Filters\SelectFilter;

class DocumentManagePage extends BasicResourceManagePage
{
    public string $title = "Manage Documents";
    protected string $menu = 'admin';

    protected function authorizeAccess(): void
    {
        $this->authorize('manage', Document::class);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(Document::query())
            ->defaultSort(function (Builder $query): Builder {
                return $query->orderBy('document_category_id')->orderBy('order');
            })
            ->reorderable('order')
            ->columns([
                TextColumn::make('title')
                    ->sortable()
                    ->searchable(),
                TextColumn::make('category.title')
                    ->sortable()
                    ->searchable(),
                TextColumn::make('type'),
                ToggleColumn::make('published'),
                ToggleColumn::make('restricted'),
                ToggleColumn::make('draft'),
            ])
            ->paginated(false)
            ->filters([
                SelectFilter::make('category')
                    ->relationship('category', 'title')
                    ->preload()
            ])
            ->recordActions([
                Action::make('view')
                    ->url(fn (Document $d) => route('documentation.show', [$d->category, $d]))
                    ->openUrlInNewTab(),
                EditAction::make()
                    ->url(fn (Document $d): string => route('admin.documents.edit', $d)),
                DeleteAction::make()
            ])
            ->headerActions([
                CreateAction::make()
                    ->url(route('admin.documents.create')),
            ]);
    }

}
