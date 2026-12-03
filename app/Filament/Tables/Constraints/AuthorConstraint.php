<?php

namespace App\Filament\Tables\Constraints;

use App\Enums\LibraryIcon;
use App\Filament\Traits\HasAuthorComponentSetup;
use Filament\Tables\Filters\QueryBuilder\Constraints\SelectConstraint;

class AuthorConstraint
{
    use HasAuthorComponentSetup;

    public static function make(string $name): SelectConstraint
    {
        return static::configureAuthorComponent(
            SelectConstraint::make($name)
        )
            ->icon(LibraryIcon::AuthorConstraint->value);
    }
}
