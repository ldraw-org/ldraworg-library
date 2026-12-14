<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\PartReleaseResource;
use App\Services\PartReleaseService;

class LatestReleaseController extends Controller
{
    /**
     * The current part release.
     */
    public function __invoke(PartReleaseService $releaseService): PartReleaseResource
    {
        return new PartReleaseResource($releaseService->currentRelease());
    }

}
