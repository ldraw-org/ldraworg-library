<?php

namespace App\Livewire\Omr\Set;

use App\Livewire\Tables\BasicTable;
use App\Models\Omr\Set;
use App\Models\Omr\Theme;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;

class Index extends BasicTable
{
    /**
     * @return Collection<int, string>
     */
    #[Computed]
    public function themePaths(): Collection
    {
        return Theme::fullPaths();
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(
                Set::query()
                    ->has('models')
                    ->with(['models' => fn (HasMany $query): HasMany => $query->without('set')])
            )
            ->defaultSort('number')
            ->columns([
                ImageColumn::make('image')
                    ->state(fn (Set $set) => $set->mainModel()->getFirstMediaUrl('image', 'thumb'))
                    ->grow(false)
                    ->extraImgAttributes(['class' => 'object-scale-down w-[35px] max-h-[75px]']),
                TextColumn::make('number')
                    ->label('Number')
                    ->searchable()
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query
                        ->orderByRaw("CAST(SUBSTRING_INDEX(sets.number, '-', 1) AS UNSIGNED) {$direction}")
                        ->orderByRaw("CAST(SUBSTRING_INDEX(sets.number, '-', -1) AS UNSIGNED) {$direction}")
                        ->orderBy('sets.number', $direction)),
                TextColumn::make('name')
                    ->label('Name')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('theme.name')
                    ->label('Theme')
                    ->state(fn (Set $set): ?string => $this->themePaths->get($set->theme_id))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('year')
                    ->label('Year')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('models_count')
                    ->label('Models')
                    ->sortable()
                    ->counts('models as models_count'),
            ])
            ->recordUrl(
                fn (Set $set): string =>
                    route('omr.sets.show', $set)
            );
    }

    #[Layout('components.layout.omr')]
    public function render(): View
    {
        return view('livewire.omr.set.index');
    }
}
