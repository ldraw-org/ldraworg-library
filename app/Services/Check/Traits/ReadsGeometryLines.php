<?php

namespace App\Services\Check\Traits;

trait ReadsGeometryLines
{
    /**
     * The part's type 2 to 5 lines, including texmap geometry.
     *
     * Texmap blocks are numbered: a line in a block's textured section has the block's number as its
     * section and one in its fallback the negative, since a renderer draws only one of the two. Other
     * lines have section 0.
     *
     * @return iterable<int, array{type: int, points: list<array{float, float, float}>, text: string, section: int}>
     *     by line number
     */
    protected function geometryLines(): iterable
    {
        $blocks = 0;
        $section = 0;
        $textureNext = false;

        foreach ($this->part->bodyLines() as $line) {
            $isTextured = $textureNext;
            $textureNext = false;

            if ($line['linetype'] == 0) {
                if (($line['meta'] ?? null) === 'texmap') {
                    switch ($line['command']) {
                        case 'START':
                            $section = ++$blocks;
                            break;
                        case 'NEXT':
                            $textureNext = true;
                            break;
                        case 'FALLBACK':
                            $section = -$blocks;
                            break;
                        case 'END':
                            $section = 0;
                            break;
                    }
                }

                if (($line['meta'] ?? null) !== 'texmap_geometry') {
                    continue;
                }
            }

            $geometry = $line['linetype'] == 0 ? $line['line'] : $line;
            $type = (int) $geometry['linetype'];
            if ($type < 2 || $type > 5) {
                continue;
            }

            yield $line['line_number'] => [
                'type' => $type,
                'points' => array_map(
                    fn (int $n): array => [(float) $geometry["x{$n}"], (float) $geometry["y{$n}"], (float) $geometry["z{$n}"]],
                    range(1, min($type, 4)),
                ),
                'text' => $line['text'],
                'section' => $isTextured ? 0 : $section,
            ];
        }
    }
}
