<?php

namespace App\Filament\Forms\Components;

use App\Models\Omr\Set;
use Filament\Forms\Components\Select;

/**
 * A set_id select that searches the OMR sets by number or name.
 */
class SetSelect
{
    public static function make(): Select
    {
        return Select::make('set_id')
            ->label('Set')
            ->searchable()
            ->getSearchResultsUsing(fn (string $search): array => Set::query()
                ->whereLike('number', "{$search}%")
                ->orWhereLike('name', "%{$search}%")
                ->orderBy('number')
                ->limit(50)
                ->get()
                ->mapWithKeys(fn (Set $set): array => [$set->id => static::label($set)])
                ->all())
            ->getOptionLabelUsing(fn ($value): ?string => ($set = Set::find($value)) ? static::label($set) : null);
    }

    public static function label(Set $set): string
    {
        return "{$set->number} - {$set->name}";
    }
}
