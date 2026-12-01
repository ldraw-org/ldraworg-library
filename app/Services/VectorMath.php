<?php

namespace App\Services;

use App\Services\Check\Enums\QuadShape;

/**
 * Geometry for LDraw line checks on [x, y, z] float triples.
 *
 * Plain arithmetic in the same order as the MathPHP Vector operations it replaced, so results match
 * exactly while avoiding an object allocation per operation (the main cost of checking large parts).
 */
class VectorMath
{
    private float $maxPointAngle;
    private float $minPointAngle;

    public function __construct()
    {
        $this->maxPointAngle = (float) config('ldraw.check.max_point_angle');
        $this->minPointAngle = (float) config('ldraw.check.min_point_angle');
    }

    /**
     * @param array{array{float, float, float}, array{float, float, float}, array{float, float, float}} $triangle
     * @return array{float, float, float}
     */
    public function triangleNormal(array $triangle): array
    {
        [$a, $b, $c] = $triangle;

        return $this->normalize($this->crossProduct($this->subtract($a, $b), $this->subtract($c, $a)));
    }

    public function angleBetweenTriangles(array $triangle1, array $triangle2): float
    {
        return $this->angleBetween($this->triangleNormal($triangle1), $this->triangleNormal($triangle2));
    }

    public function angleAtVertex(array $p1, array $p2, array $p3): float
    {
        return $this->angleBetween($this->subtract($p1, $p2), $this->subtract($p3, $p2));
    }

    public function isConvexQuad(array $quad): bool
    {
        [$p1, $p2, $p3, $p4] = $quad;

        $v1 = $this->subtract($p2, $p1);
        $v2 = $this->subtract($p3, $p2);
        $v3 = $this->subtract($p4, $p3);
        $v4 = $this->subtract($p1, $p4);

        $c1 = $this->normalize($this->crossProduct($v1, $v2));
        $c2 = $this->normalize($this->crossProduct($v2, $v3));
        $c3 = $this->normalize($this->crossProduct($v3, $v4));
        $c4 = $this->normalize($this->crossProduct($v4, $v1));

        return $this->dotProduct($c1, $c2) > 0
            && $this->dotProduct($c2, $c3) > 0
            && $this->dotProduct($c3, $c4) > 0
            && $this->dotProduct($c4, $c1) > 0;
    }

    public function hasColinearPoints(array $points): float|false
    {
        $angles = [];

        $angles[] = $this->angleAtVertex($points[0], $points[1], $points[2]);

        if (count($points) == 3) {
            $angles[] = $this->angleAtVertex($points[1], $points[2], $points[0]);
            $angles[] = $this->angleAtVertex($points[2], $points[0], $points[1]);
        } else {
            $angles[] = $this->angleAtVertex($points[1], $points[2], $points[3]);
            $angles[] = $this->angleAtVertex($points[2], $points[3], $points[0]);
            $angles[] = $this->angleAtVertex($points[3], $points[0], $points[1]);
        }

        if (max($angles) > $this->maxPointAngle) {
            return max($angles);
        } elseif (min($angles) < $this->minPointAngle) {
            return min($angles);
        }

        return false;
    }

    public function getMaxCoplanarAngle(array $points): float
    {
        return max($this->splitAngles($points));
    }

    /**
     * The angle between the normals of the two triangles each diagonal splits a quad into,
     * keyed by the vertex the diagonal starts from: 1 for the 2-4 diagonal, 0 for the 1-3 diagonal.
     *
     * @param list<array{float, float, float}> $points
     * @return array{1: float, 0: float}
     */
    public function splitAngles(array $points): array
    {
        $tri11 = [$points[0], $points[1], $points[3]];
        $tri12 = [$points[1], $points[2], $points[3]];
        $tri21 = [$points[0], $points[2], $points[3]];
        $tri22 = [$points[0], $points[1], $points[2]];

        return [
            1 => $this->angleBetweenTriangles($tri11, $tri12),
            0 => $this->angleBetweenTriangles($tri21, $tri22),
        ];
    }

    /**
     * Classifies a quad by which diagonal separates the other two vertices and which edges separate
     * the vertices beyond them. Points 1-4 in the comments are $quad[0]-$quad[3].
     *
     * @param array{array{float, float, float}, array{float, float, float}, array{float, float, float}, array{float, float, float}} $quad
     */
    public function quadShape(array $quad): QuadShape
    {
        [$p1, $p2, $p3, $p4] = $quad;

        $v12 = $this->subtract($p2, $p1);
        $v13 = $this->subtract($p3, $p1);
        $v14 = $this->subtract($p4, $p1);
        $v23 = $this->subtract($p3, $p2);
        $v24 = $this->subtract($p4, $p2);
        $v34 = $this->subtract($p4, $p3);

        // Diagonal 1-3 separates 2 and 4
        $a = $this->dotProduct($this->crossProduct($v12, $v13), $this->crossProduct($v13, $v14)) > 0;
        // Edge 1-2 separates 3 and 4
        $b = $this->dotProduct($this->crossProduct($v23, $v12), $this->crossProduct($v12, $v24)) > 0;
        // Edge 2-3 separates 1 and 4
        $c = -$this->dotProduct($this->crossProduct($v13, $v23), $this->crossProduct($v23, $v34)) > 0;

        return match (true) {
            $a && $b !== $c => QuadShape::ConcaveSplit13,
            $a => QuadShape::Convex,
            $b && $c => QuadShape::ConcaveSplit24,
            $b => QuadShape::Bowtie1423,
            $c => QuadShape::Bowtie1243,
            default => QuadShape::ConcaveSplit24,
        };
    }

    /**
     * @return array{float, float, float}
     */
    private function subtract(array $a, array $b): array
    {
        return [$a[0] - $b[0], $a[1] - $b[1], $a[2] - $b[2]];
    }

    /**
     * @return array{float, float, float}
     */
    private function crossProduct(array $a, array $b): array
    {
        return [
            ($a[1] * $b[2]) - ($a[2] * $b[1]),
            -(($a[0] * $b[2]) - ($a[2] * $b[0])),
            ($a[0] * $b[1]) - ($a[1] * $b[0]),
        ];
    }

    private function dotProduct(array $a, array $b): float
    {
        return $a[0] * $b[0] + $a[1] * $b[1] + $a[2] * $b[2];
    }

    private function length(array $a): float
    {
        return sqrt($a[0] ** 2 + $a[1] ** 2 + $a[2] ** 2);
    }

    /**
     * @return array{float, float, float}
     */
    private function normalize(array $a): array
    {
        $length = $this->length($a);

        return [$a[0] / $length, $a[1] / $length, $a[2] / $length];
    }

    /**
     * Angle in degrees, with the cosine computed as MathPHP's cosine similarity does (1 - cosine distance).
     */
    private function angleBetween(array $a, array $b): float
    {
        $cosine = 1 - (1 - ($this->dotProduct($a, $b) / ($this->length($a) * $this->length($b))));

        return rad2deg(acos($cosine));
    }
}
