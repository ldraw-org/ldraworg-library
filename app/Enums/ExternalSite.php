<?php

namespace App\Enums;

use Illuminate\Support\Str;

enum ExternalSite: string
{
    case Rebrickable = 'rebrickable';
    case BrickOwl = 'brickowl';
    case BrickLink = 'bricklink';
    case Brickset = 'brickset';

    public function url(?string $number): ?string
    {
        if (is_null($number)) {
            return null;
        }
        $urlStart = config("ldraw.external_sites.{$this->value}");
        return is_null($urlStart) ? null : $urlStart . $number;
    }

    public static function prefixes(): array
    {
        return array_map(
            fn (self $site) => strtolower($site->value),
            self::cases()
        );
    }

    /**
     * Whether the keyword is an external site number keyword, e.g. "Rebrickable 3001"
     */
    public static function isSiteKeyword(string $keyword): bool
    {
        return Str::startsWith(Str::lower($keyword), self::prefixes());
    }

    public function keywordPrefix(): string
    {
        return strtolower($this->value) . ' ';
    }
}
