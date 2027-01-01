<?php

namespace App\Services\LDraw;

/**
 * How the surface of a part differs from that of its base part.
 */
final readonly class SurfaceDifference
{
    /**
     * @param float $missingArea area, in square LDU, only the base part has
     * @param float $extraArea area, in square LDU, only the part has
     * @param SurfaceFace|null $missingFace the base part's face with the largest area missing
     * @param SurfaceFace|null $extraFace the part's face with the largest extra area
     * @param bool $isMinor whether the surfaces match within the minor distance
     */
    public function __construct(
        public float $missingArea = 0.0,
        public float $extraArea = 0.0,
        public ?SurfaceFace $missingFace = null,
        public ?SurfaceFace $extraFace = null,
        public bool $isMinor = false,
    ) {
    }

    public function isEmpty(): bool
    {
        return $this->missingArea === 0.0 && $this->extraArea === 0.0;
    }
}
