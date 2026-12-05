<?php

namespace App\Filament\Traits;

use App\Models\Document\DocumentCategory;
use Closure;
use Filament\Forms\Components\TextInput;
use Illuminate\Support\Str;

trait HasDocumentCategoryFormFields
{
    /**
     * Title and slug fields for creating or editing a category. The slug is derived from the title on
     * create and only changes afterwards when edited directly, so category URLs stay stable.
     *
     * @return array<int, TextInput>
     */
    protected function documentCategoryFields(): array
    {
        return [
            TextInput::make('title')
                ->string()
                ->required()
                ->unique(DocumentCategory::class, ignoreRecord: true)
                ->rule(fn (?DocumentCategory $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                    if (is_null($record) && DocumentCategory::where('slug', Str::slug($value))->exists()) {
                        $fail('A category with this URL slug already exists.');
                    }
                }),
            TextInput::make('slug')
                ->label('URL slug')
                ->helperText('Changing the slug changes the URL of every document in this category and breaks existing links.')
                ->required()
                ->alphaDash()
                ->unique(DocumentCategory::class, ignoreRecord: true)
                ->visible(fn (?DocumentCategory $record): bool => !is_null($record)),
        ];
    }
}
