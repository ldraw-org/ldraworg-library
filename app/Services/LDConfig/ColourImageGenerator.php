<?php

namespace App\Services\LDConfig;

use App\Models\LdrawColour;
use App\Models\Part\Part;
use App\Services\Cache\CacheKey;
use App\Services\Cache\CacheService;
use App\Services\LDraw\LDrawModelMaker;
use App\Services\Render\LDView;
use Spatie\Image\Image;
use Spatie\TemporaryDirectory\TemporaryDirectory;

/**
 * Renders each colour on a brick and keeps the image with the colour until the colour's look changes.
 */
class ColourImageGenerator
{
    protected const string BRICK = 'parts/3003.dat';
    protected const int SIZE = 96;

    /**
     * On a part, LDView draws the edge colour code as the main colour, so it is drawn as a direct colour of its value.
     */
    protected const int EDGE_COLOUR = 24;

    /**
     * Bump to render every colour again after changing how they are drawn.
     */
    protected const int VERSION = 1;

    public function __construct(
        protected LDrawModelMaker $modelMaker,
        protected LDView $ldview,
        protected CacheService $cache,
    ) {
    }

    /**
     * Renders each colour with no image, or with one drawn from other values. Does nothing without the brick.
     */
    public function generate(): void
    {
        $brick = Part::official()->firstWhere('filename', self::BRICK);
        if (is_null($brick)) {
            return;
        }

        $library = null;
        $rendered = false;
        LdrawColour::with('media')->each(function (LdrawColour $colour) use ($brick, &$library, &$rendered): void {
            $appearance = $this->appearance($colour);
            if ($colour->getFirstMedia('image')?->getCustomProperty('appearance') === $appearance) {
                return;
            }

            $library ??= $this->modelMaker->partMpd($brick);
            $code = (int) $colour->code === self::EDGE_COLOUR ? '0x2' . ltrim($colour->value, '#') : $colour->code;
            $image = $this->ldview->renderMpd(
                "0 FILE colour.ldr\r\n1 {$code} 0 0 0 1 0 0 0 1 0 0 0 1 {$brick->meta_name}\r\n{$library}",
                self::SIZE,
                self::SIZE,
                $this->edgeThickness(),
            );

            $tempDir = TemporaryDirectory::make()->deleteWhenDestroyed();
            $imagePath = $tempDir->path("{$colour->code}.png");
            imagepng($image, $imagePath);
            Image::load($imagePath)->optimize()->save($imagePath);
            $colour->addMedia($imagePath)
                ->withCustomProperties(['appearance' => $appearance])
                ->toMediaCollection('image');
            $rendered = true;
        });

        if ($rendered) {
            $this->cache->reset(CacheKey::LdrawColourDefinitions);
            $this->cache->warm(CacheKey::LdrawColourDefinitions);
        }
    }

    /**
     * LDView's EdgeThickness for the colour images, from the config.
     */
    protected function edgeThickness(): int
    {
        return (int) config('ldraw.colour_image_edge_thickness', 1);
    }

    /**
     * A fingerprint of every value that changes how the colour is drawn.
     */
    protected function appearance(LdrawColour $colour): string
    {
        return md5(json_encode([
            self::VERSION,
            $this->edgeThickness(),
            (int) $colour->code === self::EDGE_COLOUR,
            $colour->value,
            $colour->edge,
            $colour->alpha,
            $colour->luminance,
            $colour->materialDefinition(),
        ]));
    }
}
