<?php

namespace App\Services\LDraw;

/**
 * The area of one file, a part or one of its subparts, that the surface it is compared to does not have.
 */
final readonly class SurfaceFileDifference
{
    /**
     * @param string $file named as a type 1 line would
     * @param float $area in square LDU
     * @param int $line the number of the file's line with the largest area: a face, or a reference to a primitive
     * @param list<array{float, float, float}> $points the corners of the largest face, where the part places them
     */
    public function __construct(
        public string $file,
        public float $area,
        public int $line,
        public array $points,
    ) {
    }

    /**
     * The largest face as an LDraw line that can be pasted into the part.
     */
    public function face(): string
    {
        $coordinates = array_map(
            fn (float $value): string => (string) (round($value, 3) + 0.0),
            array_merge(...$this->points)
        );

        return count($this->points) . ' 16 ' . implode(' ', $coordinates);
    }
}
