<?php

namespace App\Filament\Forms\Components;

use App\Services\LDConfig\ColourLookup;
use Filament\Forms\Components\Select;

class LDrawColourSelect
{
    public static function make(string $name): Select
    {
        return Select::make($name)
            ->searchable()
            ->preload()
            ->placeholder('Select a color')
            ->allowHtml()
            ->options(static::options());
    }

    /**
     * Colour swatch labels keyed by code.
     *
     * @return array<int, string>
     */
    protected static function options(): array
    {
        return array_map(
            static function (array $colour): string {
                $textClass = $colour['is_light'] ? 'text-gray-950' : 'text-gray-50';
                $label = e("{$colour['code']} - {$colour['name']}");

                return "<span class=\"{$textClass} rounded px-2 py-1\" style=\"background-color: {$colour['value']}\">{$label}</span>";
            },
            app(ColourLookup::class)->definitions(),
        );
    }
}
