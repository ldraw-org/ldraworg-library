<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\PartsResource;
use App\Models\Part\PartEvent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\ResourceCollection;

class LatestPartsController extends Controller
{
    /**
     * The unofficial, active parts-folder parts that are not fixes of official parts, most recently
     * submitted for the first time, newest first. The optional limit query parameter sets how many,
     * from 1 to 50 (default 8).
     */
    public function __invoke(Request $request): ResourceCollection
    {
        $validated = $request->validate(['limit' => ['sometimes', 'integer', 'min:1', 'max:50']]);

        $parts = PartEvent::with(['part.media'])
            ->where('initial_submit', true)
            ->whereHas(
                'part',
                fn (Builder $query) => $query->unofficial()
                    ->partsFolderOnly()
                    ->activeParts()
                    ->doesntHave('official_part')
            )
            ->latest()
            ->take((int) ($validated['limit'] ?? 8))
            ->get()
            ->pluck('part');

        return PartsResource::collection($parts);
    }
}
