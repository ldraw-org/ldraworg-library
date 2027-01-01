<?php

namespace App\Filament\Forms\Components;

use App\Models\Omr\Set;
use App\Services\Omr\Set\Writer as SetWriter;
use Closure;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Illuminate\Validation\ValidationException;

/**
 * A set_id select that searches the OMR sets by number or name, and adds a set that is not in the
 * OMR yet from Rebrickable. Pass $useApi false to add sets only from the Rebrickable downloads.
 */
class SetSelect
{
    public static function make(bool $useApi = true): Select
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
            ->getOptionLabelUsing(fn ($value): ?string => ($set = Set::find($value)) ? static::label($set) : null)
            ->createOptionForm([
                TextInput::make('number')
                    ->required()
                    ->rules([
                        fn (): Closure => function (string $attribute, $value, Closure $fail) use ($useApi) {
                            $value = static::withSetVersion($value);
                            if (Set::where('number', $value)->exists()) {
                                $fail('Set already exists');
                                return;
                            }
                            if (is_null(app(SetWriter::class)->setData($value, $useApi))) {
                                $fail('Set number not found at Rebrickable');
                            }
                        },
                    ]),
            ])
            ->createOptionUsing(
                fn (array $data): int => app(SetWriter::class)->findFromSetNumber(static::withSetVersion($data['number']), createIfMissing: true, useApi: $useApi)?->id
                    ?? throw ValidationException::withMessages(['number' => 'Unable to add the set from Rebrickable'])
            );
    }

    public static function label(Set $set): string
    {
        return "{$set->number} - {$set->name}";
    }

    /**
     * The set number with Rebrickable's "-1" for the first set with a number when it has no qualifier.
     * Surrounding spaces and a leading "#", as in "#10349", are dropped.
     */
    public static function withSetVersion(string $number): string
    {
        $number = ltrim(trim($number), '# ');

        return preg_match('~-\d+$~', $number) ? $number : "{$number}-1";
    }
}
