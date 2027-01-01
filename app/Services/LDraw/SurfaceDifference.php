<?php

namespace App\Services\LDraw;

/**
 * How the surface of a part differs from that of its base part.
 */
final readonly class SurfaceDifference
{
    /**
     * @param list<SurfaceFileDifference> $missing what only the base part has, by file, largest area first
     * @param list<SurfaceFileDifference> $extra what only the part has, by file, largest area first
     * @param bool $isMinor whether the surfaces match within the minor distance
     */
    public function __construct(
        public array $missing = [],
        public array $extra = [],
        public bool $isMinor = false,
    ) {
    }

    public function isEmpty(): bool
    {
        return $this->missing === [] && $this->extra === [];
    }
}
