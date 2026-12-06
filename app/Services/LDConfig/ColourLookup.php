<?php

namespace App\Services\LDConfig;

use App\Models\LdrawColour;
use App\Services\Cache\CacheKey;
use App\Services\Cache\CacheService;

class ColourLookup
{
    public function __construct(
        protected CacheService $cache,
    ) {
    }

    /**
     * @return array<int, int>
     */
    public function codes(): array
    {
        return $this->cache->remember(
            CacheKey::LdrawColourCodes,
            fn () => LdrawColour::pluck('code')->all()
        );
    }

    /**
     * Every colour ordered by code, as plain data for display.
     *
     * @return array<int, array{code: int, name: string, value: string, edge: string, alpha: ?int, luminance: ?int, material: ?string, is_light: bool, edge_is_light: bool, image: ?string}> keyed by code
     */
    public function definitions(): array
    {
        return $this->cache->remember(
            CacheKey::LdrawColourDefinitions,
            fn () => LdrawColour::with('media')
                ->orderBy('code')
                ->get()
                ->mapWithKeys(fn (LdrawColour $colour) => [$colour->code => [
                    'code' => $colour->code,
                    'name' => $colour->name,
                    'value' => $colour->value,
                    'edge' => $colour->edge,
                    'alpha' => $colour->alpha,
                    'luminance' => $colour->luminance,
                    'material' => $colour->materialDefinition(),
                    'is_light' => $colour->isLight(),
                    'edge_is_light' => $colour->isEdgeLight(),
                    'image' => $colour->getFirstMediaUrl('image') ?: null,
                ]])
                ->all()
        );
    }

    /**
     * @return array<int, ?int> Rebrickable colour id keyed by LDraw colour code
     */
    public function codesToRebrickable(): array
    {
        return $this->cache->remember(
            CacheKey::LdrawColourCodesToRebrickable,
            fn () => LdrawColour::pluck('rebrickable_id', 'code')->all()
        );
    }

    /**
     * LDraw colour code keyed by Rebrickable colour id. When several codes share a Rebrickable colour
     * the first one wins.
     *
     * @return array<int, int>
     */
    public function rebrickableToCodes(): array
    {
        $codes = [];
        foreach ($this->codesToRebrickable() as $code => $rebrickableId) {
            if (!is_null($rebrickableId) && !isset($codes[$rebrickableId])) {
                $codes[$rebrickableId] = $code;
            }
        }

        return $codes;
    }
}
