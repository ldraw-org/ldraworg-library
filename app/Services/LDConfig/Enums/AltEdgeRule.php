<?php

namespace App\Services\LDConfig\Enums;

use App\Enums\Traits\CanBeOption;

/**
 * How LDCfgalt.ldr derives a colour's edge from its LDConfig.ldr definition, following the notes at the top of LDCfgalt.ldr.
 */
enum AltEdgeRule: string
{
    use CanBeOption;

    case InternalCommonMaterial = 'internal_common_material';
    case Transparent = 'transparent';
    case Chrome = 'chrome';
    case Glitter = 'glitter';
    case Speckle = 'speckle';
    case Rubber = 'rubber';
    case Pearl = 'pearl';
    case MatteMetallic = 'matte_metallic';
    case Metallic = 'metallic';
    case Fabric = 'fabric';
    case ModulexFoil = 'modulex_foil';
    case Modulex = 'modulex';
    case Fluorescent = 'fluorescent';
    case Solid = 'solid';

    /**
     * Main_Colour and Edge_Colour are the only colours placed by code: every other rule follows from the definition itself,
     * so a colour listed under the wrong heading still gets the right edge.
     *
     * @param array<string, mixed> $colour a !COLOUR line as ImprovedParser parses it
     */
    public static function for(array $colour): self
    {
        $materials = preg_split('~\h+~', $colour['material'] ?? '', flags: PREG_SPLIT_NO_EMPTY);
        $materialType = $colour['material_params']['material_type'] ?? null;

        return match (true) {
            in_array((int) $colour['code'], [16, 24], true) => self::InternalCommonMaterial,
            ! is_null($colour['alpha']) => self::Transparent,
            in_array('CHROME', $materials, true) => self::Chrome,
            $materialType === 'GLITTER' => self::Glitter,
            $materialType === 'SPECKLE' => self::Speckle,
            in_array('RUBBER', $materials, true) => self::Rubber,
            in_array('PEARLESCENT', $materials, true) => self::Pearl,
            in_array('MATTE_METALLIC', $materials, true) => self::MatteMetallic,
            in_array('METAL', $materials, true) => self::Metallic,
            $materialType === 'FABRIC' => self::Fabric,
            str_starts_with($colour['name'], 'Modulex_Foil_') => self::ModulexFoil,
            str_starts_with($colour['name'], 'Modulex_') => self::Modulex,
            str_starts_with($colour['name'], 'Fluorescent_') => self::Fluorescent,
            default => self::Solid,
        };
    }

    /**
     * @param string $value the colour's VALUE, #RRGGBB or 0xRRGGBB
     * @param string $edge the colour's LDConfig.ldr EDGE, returned for the colours whose edge is kept
     */
    public function edge(string $value, string $edge): string
    {
        $rgb = self::rgb($value);

        return match ($this) {
            self::InternalCommonMaterial,
            self::Transparent,
            self::Chrome,
            self::Glitter,
            self::Speckle,
            self::MatteMetallic => $edge,
            self::ModulexFoil => self::luma($rgb) < 0.5 ? '#808080' : '#C0C0C0',
            self::Rubber => self::shiftLightness($rgb, -0.2),
            self::Pearl,
            self::Fabric,
            self::Modulex => self::shiftLightness($rgb, -0.1),
            self::Metallic,
            self::Fluorescent => self::shiftLightness($rgb, 0.1),
            self::Solid => self::shiftLightness($rgb, self::hsl($rgb)[2] > 0.25 ? -0.1 : 0.1),
        };
    }

    protected function customLabel(): ?string
    {
        return match ($this) {
            self::InternalCommonMaterial => 'Internal Common Material (CODE 16 or 24): kept',
            self::Transparent => 'Transparent (ALPHA): kept',
            self::Chrome => 'Chrome: kept',
            self::Glitter => 'Glitter: kept',
            self::Speckle => 'Speckle: kept',
            self::Rubber => 'Rubber: lightness -20',
            self::Pearl => 'Pearl: lightness -10',
            self::MatteMetallic => 'Matte Metallic: no rule, kept',
            self::Metallic => 'Metallic: lightness +10',
            self::Fabric => 'Fabric: lightness -10',
            self::ModulexFoil => 'Modulex foil: #808080 below 50% luma, else #C0C0C0',
            self::Modulex => 'Modulex: lightness -10',
            self::Fluorescent => 'Fluorescent Paint: lightness +10',
            self::Solid => 'Solid: lightness -10 above 25%, else +10',
        };
    }

    /**
     * @return array{float, float, float} red, green and blue from 0 to 1
     */
    protected static function rgb(string $value): array
    {
        $hex = substr($value, -6);

        return [hexdec(substr($hex, 0, 2)) / 255, hexdec(substr($hex, 2, 2)) / 255, hexdec(substr($hex, 4, 2)) / 255];
    }

    /**
     * Perceived brightness from 0 to 1, with the Rec. 709 weights.
     *
     * @param array{float, float, float} $rgb
     */
    protected static function luma(array $rgb): float
    {
        return 0.2126 * $rgb[0] + 0.7152 * $rgb[1] + 0.0722 * $rgb[2];
    }

    /**
     * @param array{float, float, float} $rgb
     * @return array{float, float, float} hue, saturation and lightness from 0 to 1
     */
    protected static function hsl(array $rgb): array
    {
        $max = max($rgb);
        $min = min($rgb);
        $lightness = ($max + $min) / 2;
        $delta = $max - $min;
        if ($delta == 0) {
            return [0.0, 0.0, $lightness];
        }

        $saturation = $lightness > 0.5 ? $delta / (2 - $max - $min) : $delta / ($max + $min);
        [$r, $g, $b] = $rgb;
        $hue = match ($max) {
            $r => ($g - $b) / $delta + ($g < $b ? 6 : 0),
            $g => ($b - $r) / $delta + 2,
            default => ($r - $g) / $delta + 4,
        };

        return [$hue / 6, $saturation, $lightness];
    }

    /**
     * Moves the lightness by the given amount, kept between black and white, and returns the colour as #RRGGBB.
     *
     * @param array{float, float, float} $rgb
     */
    protected static function shiftLightness(array $rgb, float $amount): string
    {
        [$hue, $saturation, $lightness] = self::hsl($rgb);
        $lightness = min(1, max(0, $lightness + $amount));
        if ($saturation == 0) {
            $channels = [$lightness, $lightness, $lightness];
        } else {
            $q = $lightness < 0.5 ? $lightness * (1 + $saturation) : $lightness + $saturation - $lightness * $saturation;
            $p = 2 * $lightness - $q;
            $channels = [
                self::hueToChannel($p, $q, $hue + 1 / 3),
                self::hueToChannel($p, $q, $hue),
                self::hueToChannel($p, $q, $hue - 1 / 3),
            ];
        }

        return '#' . implode('', array_map(fn (float $channel): string => sprintf('%02X', (int) round($channel * 255)), $channels));
    }

    protected static function hueToChannel(float $p, float $q, float $hue): float
    {
        $hue = $hue < 0 ? $hue + 1 : ($hue > 1 ? $hue - 1 : $hue);

        return match (true) {
            $hue < 1 / 6 => $p + ($q - $p) * 6 * $hue,
            $hue < 1 / 2 => $q,
            $hue < 2 / 3 => $p + ($q - $p) * (2 / 3 - $hue) * 6,
            default => $p,
        };
    }
}
