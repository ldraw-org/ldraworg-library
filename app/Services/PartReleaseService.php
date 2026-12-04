<?php

namespace App\Services;

use App\Models\Part\PartRelease;
use App\Services\Cache\CacheKey;
use App\Services\Cache\CacheService;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class PartReleaseService
{
    public function __construct(
        protected CacheService $cache
    ) {
    }

    /**
     * The current release, cached with only its image media loaded: enough for the latest update card
     * without carrying every view image of the release. Other collections read from it come back empty.
     */
    public function currentRelease(): PartRelease
    {
        return $this->cache->remember(
            CacheKey::PartReleaseCurrent,
            fn () => PartRelease::current()?->load(['media' => fn (MorphMany $query) => $query->where('collection_name', 'image')]),
        );
    }
}
