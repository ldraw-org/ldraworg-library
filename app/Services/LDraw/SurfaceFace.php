<?php

namespace App\Services\LDraw;

/**
 * A type 3 or 4 line of a part or one of its subfiles.
 */
final readonly class SurfaceFace
{
    /**
     * @param string $file the file the line is in, named as a type 1 line would
     * @param int $line its line number in that file
     * @param list<array{float, float, float}> $points its corners, where the part places them
     */
    public function __construct(
        public string $file,
        public int $line,
        public array $points,
    ) {
    }

    /**
     * The face as an LDraw line that can be pasted into the part.
     */
    public function toLDraw(): string
    {
        $coordinates = array_map(
            fn (float $value): string => (string) (round($value, 3) + 0.0),
            array_merge(...$this->points)
        );

        return count($this->points) . ' 16 ' . implode(' ', $coordinates);
    }
}
