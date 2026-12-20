<?php

namespace App\Livewire\Dashboard\Admin\Pages;

use App\Filament\Tables\Filters\AuthorFilter;
use App\Livewire\Dashboard\BasicResourceManagePage;
use App\Models\Part\UnknownPartNumber;
use Filament\Actions\BulkAction;
use Filament\Actions\DeleteAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class UnknownPartNumberManagePage extends BasicResourceManagePage
{
    public string $title = 'Manage uXXXX Number Reservations';
    protected string $menu = 'admin';

    protected function authorizeAccess(): void
    {
        $this->authorize('manage', UnknownPartNumber::class);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(UnknownPartNumber::with(['user', 'parts']))
            ->defaultSort('number')
            ->columns([
                TextColumn::make('number')
                    ->state(fn (UnknownPartNumber $unk): string => $unk->name)
                    ->sortable()
                    ->searchable(query: fn (Builder $query, string $search): Builder =>
                        $query->where('number', (int) ltrim(strtolower(trim($search)), 'u'))),
                TextColumn::make('user.name')
                    ->label('Reserved By')
                    ->sortable()
                    ->searchable(),
                TextColumn::make('parts.filename')
                    ->label('Used By')
                    ->listWithLineBreaks()
                    ->limitList(3)
                    ->expandableLimitedList()
                    ->placeholder('Unused'),
                TextColumn::make('notes')
                    ->wrap(),
                TextColumn::make('created_at')
                    ->label('Reserved On')
                    ->date()
                    ->sortable(),
            ])
            ->filters([
                Filter::make('stale')
                    ->label('Only unused for over a year')
                    ->query(fn (Builder $query): Builder => $query->stale())
                    ->toggle(),
                AuthorFilter::make('user_id')
                    ->label('Reserved By'),
            ], layout: FiltersLayout::AboveContent)
            ->deferFilters(false)
            ->checkIfRecordIsSelectableUsing(fn (UnknownPartNumber $unk): bool => $unk->parts->isEmpty())
            ->recordActions([
                DeleteAction::make()
                    ->label('Remove')
                    ->modalHeading(fn (UnknownPartNumber $unk): string => "Remove the reservation of {$unk->name}?")
                    ->visible(fn (UnknownPartNumber $unk): bool => $unk->parts->isEmpty()),
            ])
            ->toolbarActions([
                BulkAction::make('remove')
                    ->label('Remove selected')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading('Remove the selected reservations?')
                    ->modalDescription('Reservations in use by a part are kept.')
                    ->action(fn (Collection $records) => $this->removeUnused($records))
                    ->deselectRecordsAfterCompletion(),
            ]);
    }

    /**
     * Removes the reservations no part uses, checked again here because the selection comes from the browser.
     *
     * @param Collection<int, UnknownPartNumber> $records
     */
    protected function removeUnused(Collection $records): void
    {
        UnknownPartNumber::whereKey($records->modelKeys())->doesntHave('parts')->delete();
    }
}
