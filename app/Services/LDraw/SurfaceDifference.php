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
     * @param array{float, float, float}|null $location a point in the largest piece that differs
     * @param bool $isMinor whether the surfaces match within the minor distance
     */
    public function __construct(
        public float $missingArea = 0.0,
        public float $extraArea = 0.0,
        public ?array $location = null,
        public bool $isMinor = false,
    ) {
    }

    public function isEmpty(): bool
    {
        return $this->location === null;
    }
}
