<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

#[Unguarded]
class LdrawColour extends Model implements HasMedia
{
    use HasFactory;
    use InteractsWithMedia;

    /**
    * @return array{
    *     'chrome': 'boolean',
    *     'pearlescent': 'boolean',
    *     'rubber': 'boolean',
    *     'matte_metallic': 'boolean',
    *     'metal': 'boolean',
    *     'glitter': 'boolean',
    *     'speckle': 'boolean',
    *     'fabric': 'boolean'
    * }
    */
    protected function casts(): array
    {
        return [
            'chrome' => 'boolean',
            'pearlescent' => 'boolean',
            'rubber' => 'boolean',
            'matte_metallic' => 'boolean',
            'metal' => 'boolean',
            'glitter' => 'boolean',
            'speckle' => 'boolean',
            'fabric' => 'boolean',
        ];
    }

    /**
     * The colour rendered on a brick, kept until the colour's look changes.
     */
    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('image')->singleFile();
    }

    /*
        public function category(): BelongsTo
        {
            return $this->belongsTo(LdrawColourCategory::class, 'ldraw_colour_category_id', 'id');
        }

        public function ldconfigs(): BelongsToMany
        {
            return $this->belongsToMany(Ldconfig::class, 'ldconfigs_ldraw_colours', 'ldraw_colour_id', 'ldconfig_id');
        }
    */

    /**
     * Whether the colour's value is light enough to call for dark text on top of it.
     */
    public function isLight(): bool
    {
        return self::hexIsLight($this->value);
    }

    /**
     * Whether the colour's edge is light enough to call for dark text on top of it.
     */
    public function isEdgeLight(): bool
    {
        return self::hexIsLight($this->edge);
    }

    /**
     * Whether a #RRGGBB colour's relative luminance is above the point where dark text reads better than light.
     */
    protected static function hexIsLight(string $hex): bool
    {
        $int = hexdec(ltrim($hex, '#'));
        $channels = array_map(
            static function (int $channel): float {
                $value = $channel / 255.0;

                return $value <= 0.03928 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
            },
            [0xFF & ($int >> 0x10), 0xFF & ($int >> 0x8), 0xFF & $int],
        );

        return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2] > 0.179;
    }

    /**
     * The finish and MATERIAL parameters as written at the end of the colour's LDConfig line, or null for none.
     */
    public function materialDefinition(): ?string
    {
        $parts = array_keys(array_filter([
            'CHROME' => $this->chrome,
            'PEARLESCENT' => $this->pearlescent,
            'RUBBER' => $this->rubber,
            'MATTE_METALLIC' => $this->matte_metallic,
            'METAL' => $this->metal,
        ]));

        $type = match (true) {
            $this->glitter => 'GLITTER',
            $this->speckle => 'SPECKLE',
            $this->fabric => 'FABRIC',
            default => null,
        };
        if (!is_null($type)) {
            $parts[] = "MATERIAL {$type}";
            $params = [
                'VALUE' => $this->material_value,
                'ALPHA' => $this->material_alpha,
                'LUMINANCE' => $this->material_luminance,
                'FRACTION' => $this->material_fraction,
                'VFRACTION' => $this->material_vfraction,
                'SIZE' => $this->material_size,
                'MINSIZE' => $this->material_minsize,
                'MAXSIZE' => $this->material_maxsize,
            ];
            foreach ($params as $name => $value) {
                if (!is_null($value)) {
                    $parts[] = "{$name} {$value}";
                }
            }
            if (!is_null($this->material_fabric_type)) {
                $parts[] = $this->material_fabric_type;
            }
        }

        return $parts === [] ? null : implode(' ', $parts);
    }
}
