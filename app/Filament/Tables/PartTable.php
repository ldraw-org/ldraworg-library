<?php

namespace App\Filament\Tables;

use Filament\Actions\Action;
use App\Filament\Actions\Part\Download\PartFileDownloadAction;
use App\Filament\Actions\Part\Download\PartZipFileDownloadAction;
use App\Filament\Tables\Columns\PartStatusColumn;
use App\Models\Part\Part;
use Filament\Support\Enums\Alignment;
use Filament\Support\Enums\FontFamily;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\Layout\Split;
use Filament\Tables\Columns\Layout\Stack;
use Filament\Tables\Columns\SpatieMediaLibraryImageColumn;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Builder;

class PartTable
{
    public static function columns(): array
    {
        return [
            Split::make([
                SpatieMediaLibraryImageColumn::make('image')
                    ->collection('image')
                    ->conversion('thumb')
                    ->grow(false)
                    ->extraImgAttributes(['class' => 'object-scale-down w-[35px] max-h-[75px]']),
                Stack::make([
                    TextColumn::make('filename')
                    ->weight(FontWeight::Bold)
                    ->sortable(),
                TextColumn::make('description')
                    ->extraCellAttributes(['class' => 'whitespace-pre-wrap'])
                    ->fontFamily(FontFamily::Mono)
                    ->sortable(),
                TextColumn::make('updated_at')
                    ->label('Date Updated')
                    ->sortable()
                    ->extraAttributes(['class' => 'hidden'])
                    ->extraHeaderAttributes(['class' => 'hidden'])
                ])->alignment(Alignment::Start),
                PartStatusColumn::make('part_status')
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderByStatus($direction))
                    ->grow(false)
                    ->label('Status')
            ])->from('md'),
        ];
    }

    public static function actions(): array
    {
        return [
            PartFileDownloadAction::make()
                ->color('info')
                ->button()
                ->outlined(),
            PartZipFileDownloadAction::make()
                ->color('info')
                ->button()
                ->outlined()
                ->visible(fn (Part $part) => $part->isUnofficial() && $part->type->inPartsFolder()),
            Action::make('updated')
                ->url(fn (Part $part) => route('parts.show', $part->unofficial_part->id))
                ->label(fn (Part $part) => ' Tracker Update: ' . $part->unofficial_part->statusCode())
                ->button()
                ->outlined()
                ->visible(fn (Part $part) => !is_null($part->unofficial_part)),
        ];
    }
}
