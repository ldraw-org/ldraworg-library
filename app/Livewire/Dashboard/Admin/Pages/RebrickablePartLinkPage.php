<?php

namespace App\Livewire\Dashboard\Admin\Pages;

use App\Enums\LibraryIcon;
use App\Livewire\Dashboard\BasicResourceManagePage;
use App\Models\Part\Part;
use App\Models\RebrickablePart;
use App\Services\Part\RebrickableSync;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

/**
 * Parts that can have a Rebrickable part but have none (or only a local placeholder sticker sheet), plus the
 * parts linked by hand, with an action to link one to a Rebrickable part.
 */
class RebrickablePartLinkPage extends BasicResourceManagePage
{
    public string $title = 'Link Rebrickable Parts';
    protected string $menu = 'admin';

    public function mount(): void
    {
        $this->authorize('linkRebrickable', Part::class);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(
                Part::canHaveRebrickablePart()
                    ->with('rebrickable_part')
                    ->where(
                        fn (Builder $query): Builder => $query
                            ->whereNull('rebrickable_part_id')
                            ->orWhere('rebrickable_part_manual', true)
                            ->orWhereRelation('rebrickable_part', 'is_local', true)
                    )
            )
            ->defaultSort('filename')
            ->columns([
                TextColumn::make('filename')
                    ->weight(FontWeight::Bold)
                    ->sortable()
                    ->searchable(),
                TextColumn::make('description')
                    ->sortable()
                    ->searchable()
                    ->wrap(),
                TextColumn::make('library')
                    ->state(fn (Part $part): string => $part->isUnofficial() ? 'Unofficial' : 'Official'),
                TextColumn::make('rebrickable_part.number')
                    ->label('Rebrickable Part')
                    ->description(fn (Part $part): ?string => $part->rebrickable_part?->name)
                    ->badge(fn (Part $part): bool => $part->rebrickable_part_manual)
                    ->tooltip(fn (Part $part): ?string => $part->rebrickable_part_manual ? 'Linked by hand' : null)
                    ->placeholder('None'),
            ])
            ->filters([
                TernaryFilter::make('rebrickable_part_manual')
                    ->label('Linked by hand'),
                TernaryFilter::make('official')
                    ->label('Library')
                    ->trueLabel('Official')
                    ->falseLabel('Unofficial')
                    ->queries(
                        true: fn (Builder $query): Builder => $query->official(),
                        false: fn (Builder $query): Builder => $query->unofficial(),
                    ),
            ])
            ->recordActions([
                Action::make('linkRebrickablePart')
                    ->label('Link')
                    ->icon(LibraryIcon::LinkOn)
                    ->modalHeading(fn (Part $part): string => "Link {$part->filename} to a Rebrickable part")
                    ->fillForm(fn (Part $part): array => [
                        'rebrickable_part_id' => $part->rebrickable_part_manual ? $part->rebrickable_part_id : null,
                    ])
                    ->schema([
                        Select::make('rebrickable_part_id')
                            ->label('Rebrickable part')
                            ->helperText('Search by Rebrickable part number or name')
                            ->searchable()
                            ->getSearchResultsUsing(fn (string $search): array => RebrickablePart::query()
                                ->where('is_local', false)
                                ->where(
                                    fn (Builder $query): Builder => $query
                                        ->whereLike('number', "{$search}%")
                                        ->orWhereLike('name', "%{$search}%")
                                )
                                ->orderBy('number')
                                ->limit(50)
                                ->get()
                                ->mapWithKeys(fn (RebrickablePart $rbPart): array => [$rbPart->id => $this->rebrickablePartLabel($rbPart)])
                                ->all())
                            ->getOptionLabelUsing(fn ($value): ?string => ($rbPart = RebrickablePart::find($value)) ? $this->rebrickablePartLabel($rbPart) : null)
                            ->rules([Rule::exists(RebrickablePart::class, 'id')->where('is_local', false)])
                            ->required(),
                    ])
                    ->action(function (Part $part, array $data, Action $action): void {
                        app(RebrickableSync::class)->linkManually($part, RebrickablePart::findOrFail($data['rebrickable_part_id']));
                        $action->success();
                    })
                    ->successNotificationTitle('Rebrickable part linked'),
            ])
            ->recordUrl(fn (Part $part): string => route('parts.show', $part));
    }

    protected function rebrickablePartLabel(RebrickablePart $rbPart): string
    {
        return "{$rbPart->number} - {$rbPart->name}";
    }
}
