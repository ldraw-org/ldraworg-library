<?php

namespace App\Livewire\Omr\Set;

use App\Livewire\Tables\BasicTable;
use App\Models\Omr\Set;
use App\Models\Omr\Theme;
use Filament\Forms\Components\TextInput;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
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
     * Every theme with its full "Parent > Child" theme_path and dotted id path, keyed by id.
     *
     * @return Collection<int, Theme>
     */
    #[Computed]
    public function themeTree(): Collection
    {
        return Theme::tree()->get()->keyBy('id');
    }

    /**
     * Themes that hold OMR sets, plus their parent themes.
     *
     * @return array<int, string>
     */
    protected function themeOptions(): array
    {
        $usedThemeIds = Set::query()->has('models')->distinct()->pluck('theme_id')->all();
        $ancestorIds = $this->themeTree
            ->only($usedThemeIds)
            ->flatMap(fn (Theme $theme): array => explode('.', $theme->path))
            ->unique()
            ->all();

        return $this->themeTree->only($ancestorIds)->pluck('theme_path', 'id')->sort()->all();
    }

    /**
     * The given themes and all of their sub-themes.
     *
     * @param array<int, int|string> $themeIds
     * @return list<int>
     */
    protected function themeIdsWithin(array $themeIds): array
    {
        return $this->themeTree
            ->filter(fn (Theme $theme): bool => array_intersect(explode('.', $theme->path), $themeIds) !== [])
            ->keys()
            ->all();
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
                    ->state(fn (Set $set): ?string => $this->themeTree->get($set->theme_id)?->theme_path)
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
            ->filters([
                SelectFilter::make('theme')
                    ->label('Theme')
                    ->multiple()
                    ->searchable()
                    ->options(fn (): array => $this->themeOptions())
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        $data['values'] ?? [],
                        fn (Builder $query, array $themeIds): Builder => $query->whereIn('sets.theme_id', $this->themeIdsWithin($themeIds)),
                    )),
                Filter::make('year')
                    ->schema([
                        TextInput::make('from')
                            ->label('Year from')
                            ->integer(),
                        TextInput::make('until')
                            ->label('Year until')
                            ->integer(),
                    ])
                    ->columns(2)
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when(
                            $data['from'] ?? null,
                            fn (Builder $query, string $year): Builder => $query->where('sets.year', '>=', (int) $year),
                        )
                        ->when(
                            $data['until'] ?? null,
                            fn (Builder $query, string $year): Builder => $query->where('sets.year', '<=', (int) $year),
                        ))
                    ->indicateUsing(function (array $data): ?string {
                        $from = $data['from'] ?? null;
                        $until = $data['until'] ?? null;

                        return match (true) {
                            filled($from) && filled($until) => "Year: {$from}–{$until}",
                            filled($from) => "Year from {$from}",
                            filled($until) => "Year until {$until}",
                            default => null,
                        };
                    }),
                TernaryFilter::make('complete')
                    ->label('Completeness')
                    ->placeholder('All sets')
                    ->trueLabel('Has a complete model')
                    ->falseLabel('Has a model missing parts, patterns or stickers')
                    ->queries(
                        true: fn (Builder $query): Builder => $query->whereHas(
                            'models',
                            fn (Builder $query): Builder => $query
                                ->where('missing_parts', false)
                                ->where('missing_patterns', false)
                                ->where('missing_stickers', false),
                        ),
                        false: fn (Builder $query): Builder => $query->whereHas(
                            'models',
                            fn (Builder $query): Builder => $query->where(
                                fn (Builder $query): Builder => $query
                                    ->where('missing_parts', true)
                                    ->orWhere('missing_patterns', true)
                                    ->orWhere('missing_stickers', true),
                            ),
                        ),
                        blank: fn (Builder $query): Builder => $query,
                    ),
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
