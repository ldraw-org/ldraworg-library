<?php

namespace App\Services\Check\Enums;

use App\Enums\Traits\CanBeOption;

/**
 * The shape of a type 4 quad, named for the vertices (1-4) that repair it.
 */
enum QuadShape: string
{
    use CanBeOption;

    case Convex = 'convex';
    case ConcaveSplit13 = 'concave.13';
    case ConcaveSplit24 = 'concave.24';
    case Bowtie1423 = 'bowtie.1423';
    case Bowtie1243 = 'bowtie.1243';

    /**
     * The 0-based vertex orders of the polygons that replace the quad, keeping its winding.
     * A bowtie keeps the winding of its first three vertices.
     *
     * @return list<list<int>>
     */
    public function repairedVertexOrders(): array
    {
        return match ($this) {
            self::Convex => [[0, 1, 2, 3]],
            self::ConcaveSplit13 => [[0, 1, 2], [0, 2, 3]],
            self::ConcaveSplit24 => [[1, 2, 3], [1, 3, 0]],
            self::Bowtie1423 => [[0, 3, 1, 2]],
            self::Bowtie1243 => [[0, 1, 3, 2]],
        };
    }
}
