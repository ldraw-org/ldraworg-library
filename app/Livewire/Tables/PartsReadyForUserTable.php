<?php

namespace App\Livewire\Tables;

use App\Filament\Tables\PartTable;
use App\Enums\PartStatus;
use App\Models\Part\Part;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class PartsReadyForUserTable extends BasicTable
{
    public function table(Table $table): Table
    {
        $votableParts = Part::whereIn('part_status', [PartStatus::Needs1MoreVote, PartStatus::Needs2MoreVotes])
            ->whereDoesntHave('votes', fn (Builder $query) => $query->where('user_id', Auth::user()->id));

        return $table
            ->query(
                Part::with('media', 'votes', 'official_part')
                    ->unofficial()
                    ->partsFolderOnly()
                    ->whereIn('id', Part::idsUsing($votableParts, includeSelf: true))
                    ->whereNotIn('id', Part::idsUsing(Part::where('part_status', PartStatus::ErrorsFound), includeSelf: true))
            )
            ->defaultSort('created_at', 'asc')
            ->heading('Parts Ready For My Vote')
            ->description('The parts listed here have at least one subpart that can be voted on by you. Visit the part detail page and click on the uncertified subparts accordian to view what parts need votes.')
            ->columns(PartTable::columns())
            ->filters([
                TernaryFilter::make('exclude_fixes')
                    ->label('Fix Status')
                    ->placeholder('All Parts')
                    ->trueLabel('Exclude official part fixes')
                    ->falseLabel('Only official part fixes')
                    ->queries(
                        true: fn (Builder $query): Builder => $query->doesntHave('official_part'),
                        false: fn (Builder $query): Builder => $query->has('official_part'),
                        blank: fn (Builder $query): Builder => $query,
                    ),
            ])
            ->recordUrl(fn (Part $p): string => route('parts.show', $p))
            ->queryStringIdentifier('partReadyForUser');
    }

}
