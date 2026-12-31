<?php

namespace App\Services\Check\Enums;

use App\Enums\Traits\CanBeOption;
use App\Services\Check\Contracts\CheckItem;
use App\Services\Check\Enums\Traits\HasMessage;
use Filament\Support\Contracts\HasLabel;

enum PartWarning: string implements CheckItem, HasLabel
{
    use CanBeOption;
    use HasMessage;

    case WarningRetiredCategory = 'warning.minifigcategory';
    case WarningNotCoplanar = 'warning.notcoplaner';
    case WarningStickerColor = 'warning.stickercolor';
    case WarningLicense = 'warning.license';
    case WarningDescriptionNumberSpaces = 'warning.descriptionnumbers';
    case WarningPreviewInvalid = 'warning.previewinvalid';
    case WarningUnknownNumberReserved = 'warning.unknownnumberreserved';
    case WarningBasePartMismatch = 'warning.basepartmismatch';

    public function type(): CheckType
    {
        return CheckType::Warning;
    }

    public function isMultiLine(): bool
    {
        return match($this) {
            self::WarningNotCoplanar => true,
            default => false,
        };
    }

    public function isDismissable(): bool
    {
        return match ($this) {
            self::WarningStickerColor,
            self::WarningDescriptionNumberSpaces,
            self::WarningBasePartMismatch => true,
            default => false,
        };
    }

    public function multiLineHeader(): ?string
    {
        return match($this) {
            self::WarningNotCoplanar => 'Quad is not coplanar',
            default => null
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::WarningNotCoplanar => 'Line :line, quad is not coplanar (angle :value)',
            self::WarningRetiredCategory => 'Category: :type is retired, :value',
            self::WarningStickerColor => 'Ensure stickers that are not color 16 are applied to defined transparent surfaces',
            self::WarningLicense => 'Parts without CC BY 4.0 license may not be released',
            self::WarningDescriptionNumberSpaces => 'Number in description may need a leading space',
            self::WarningPreviewInvalid => 'PREVIEW line uses non-standard values, reverting to default',
            self::WarningUnknownNumberReserved => ':value is reserved by :type, check with them before using it',
            self::WarningBasePartMismatch => 'Geometry differs from base part :type: :value',
        };
    }
}
