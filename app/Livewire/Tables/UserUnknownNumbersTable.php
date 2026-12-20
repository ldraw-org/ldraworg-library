<?php

namespace App\Livewire\Tables;

use App\Models\Part\Part;
use App\Models\Part\UnknownPartNumber;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\TextInputColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use LaraZeus\Quantity\Components\Quantity;

class UserUnknownNumbersTable extends BasicTable
{
    public function table(Table $table): Table
    {
        return $table
            ->query(
                UnknownPartNumber::with('parts')
                    ->where('user_id', Auth::user()->id)
                    ->where(
                        fn (Builder $query) =>
                        $query->orDoesntHave('parts')->orWhereHas(
                            'parts',
                            fn (Builder $query2) =>
                            $query2->unofficial()->doesntHave('official_part')
                        )
                    )
            )
            ->heading('uXXXX Numbers Assigned to Me')
            ->columns([
                TextColumn::make('number')
                    ->state(fn (UnknownPartNumber $unk) => $unk->name)
                    ->copyable()
                    ->copyMessage('Copied')
                    ->sortable(),
                TextColumn::make('parts')
                    ->label('Used By')
                    ->state(fn (UnknownPartNumber $unk): array => $unk->parts
                        ->sortBy('filename')
                        ->map(fn (Part $part): string => sprintf(
                            '<a href="%s" class="underline">%s</a> %s',
                            e(route('parts.show', $part)),
                            e(basename($part->filename)),
                            e($part->description),
                        ))
                        ->values()
                        ->all())
                    ->html()
                    ->listWithLineBreaks()
                    ->placeholder('Unused')
                    ->wrap(),
                TextColumn::make('created_at')
                    ->label('Reserved On')
                    ->date()
                    ->sortable(),
                TextInputColumn::make('notes')
                    ->rules(['nullable', 'max:255']),
            ])
            ->defaultSort('number', 'asc')
            ->recordActions([
                DeleteAction::make('delete')
                    ->modalHeading(fn (UnknownPartNumber $unk) => "Remove your reservation of {$unk->name}?")
                    ->modalDescription('Are you sure you\'d like to remove this number from your reservation list? This cannot be undone.')
                    ->visible(fn (UnknownPartNumber $unk) => $unk->parts->isEmpty())
            ])
            ->headerActions([
                Action::make('request')
                    ->label('Request Numbers')
                    ->visible(fn (): bool => Auth::user()?->can('create', UnknownPartNumber::class) ?? false)
                    ->schema([
                        Quantity::make('request_number')
                            ->label('How many numbers are you requesting?')
                            ->default(1)
                            ->maxValue(10)
                            ->minValue(1)
                            ->required()
                    ])
                    ->action(fn (array $data) => $this->notifyReserved(
                        $this->reserveNumbers((int) $data['request_number']),
                        (int) $data['request_number'],
                    ))
            ])
            ->paginated(false);
    }

    /**
     * Reserves the lowest free numbers for the current user: 9000 to 9999 first, then 0001 to 8999. A number taken by
     * someone else in the meantime is skipped.
     *
     * @return list<UnknownPartNumber> the reservations made
     */
    protected function reserveNumbers(int $count): array
    {
        $taken = UnknownPartNumber::pluck('number')->all();
        $reserved = [];
        foreach (array_diff([...range(9000, 9999), ...range(1, 8999)], $taken) as $number) {
            if (count($reserved) >= $count) {
                break;
            }
            try {
                $reserved[] = UnknownPartNumber::create(['number' => $number, 'user_id' => Auth::user()->id]);
            } catch (UniqueConstraintViolationException) {
                continue;
            }
        }

        return $reserved;
    }

    /**
     * @param list<UnknownPartNumber> $reserved
     */
    protected function notifyReserved(array $reserved, int $requested): void
    {
        if ($reserved === []) {
            Notification::make()->title('No uXXXX numbers are left to reserve')->danger()->send();

            return;
        }

        $names = implode(', ', array_map(fn (UnknownPartNumber $unk): string => $unk->name, $reserved));
        $notification = Notification::make()->body($names);
        if (count($reserved) < $requested) {
            $notification->title('Only ' . count($reserved) . " of {$requested} numbers were left and are now reserved")->warning();
        } else {
            $notification->title('Reserved for you')->success();
        }
        $notification->send();
    }
}
