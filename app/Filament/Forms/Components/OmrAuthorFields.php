<?php

namespace App\Filament\Forms\Components;

use App\Enums\License;
use App\Services\Omr\OmrModel\CompliantFileMaker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;

/**
 * The author and license fields of OMR compliance: the author by real name and forum username, and a
 * license limited to those an OMR model may have.
 */
class OmrAuthorFields
{
    /**
     * The real name and username side by side, with any other fields after them.
     *
     * @param list<TextInput> $fields
     */
    public static function make(?TextInput $name = null, ?TextInput $username = null, array $fields = []): Grid
    {
        return Grid::make(['default' => 1, 'md' => 2])
            ->schema([$name ?? static::name(), $username ?? static::username(), ...$fields]);
    }

    public static function name(): TextInput
    {
        return TextInput::make('author_name')
            ->label('Author Real Name')
            ->required();
    }

    public static function username(): TextInput
    {
        return TextInput::make('author_username')
            ->label('Author Username')
            ->helperText('The LDraw.org forum username')
            ->required()
            ->regex('~^[A-Za-z0-9_.-]+$~');
    }

    public static function license(): Select
    {
        return Select::make('license')
            ->options(License::options(CompliantFileMaker::LICENSES))
            ->required();
    }
}
