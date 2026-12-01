<?php

namespace App\Services\Check\PartChecks;

use App\Services\Check\Enums\PartError;
use App\Services\Check\Enums\PartWarning;
use App\Services\LDConfig\ColourLookup;
use App\Services\VectorMath;
use App\Services\Check\BaseCheck;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use MathPHP\LinearAlgebra\MatrixFactory;

class ValidLines extends BaseCheck
{
    public const DECIMAL_PRECISION_PATTERN = '~\.\d{6,}~';
    // One zero straight after the point (1.0) is allowed
    public const TRAILING_ZEROS_PATTERN = '~\.(?!0(?:\h|$))\d*0(?=\h|$)~';
    public const LEADING_ZEROS_PATTERN = '~(?<=\h|^)-?0\d+\.?\d*(?=\h|$)~';

    private float $coplanarAngleError;
    private float $coplanarAngleWarning;

    public function __construct(
        protected VectorMath $vector,
        protected ColourLookup $colours,
    ) {
        $this->coplanarAngleError = (float) config('ldraw.check.coplanar_angle_error');
        $this->coplanarAngleWarning = (float) config('ldraw.check.coplanar_angle_warning');
    }

    public function check(): iterable
    {

        foreach ($this->part->invalidLines() as $line) {
            yield $this->error(PartError::LineInvalid, line_number: $line['line_number'], text: $line['text']);
        }

        $codes = $this->colours->codes();
        foreach ($this->part->bodyLines()->whereIn('linetype', [0,1,2,3,4,5]) as $line) {
            if ($line['linetype'] == 0 && Arr::get($line, 'meta') != 'texmap_geometry') {
                continue;
            } elseif ($line['linetype'] == 0 && Arr::get($line, 'meta') == 'texmap_geometry') {
                $line['line']['text'] = $line['text'];
                $line['line']['line_number'] = $line['line_number'];
                $line = $line['line'];
            }
            if ($line['linetype'] != 0) {
                if (preg_match(self::DECIMAL_PRECISION_PATTERN, $line['text'])) {
                    yield $this->error(PartError::DecimalPrecision, line_number: $line['line_number'], text: $line['text']);
                }
                if (preg_match(self::TRAILING_ZEROS_PATTERN, $line['text'])) {
                    yield $this->error(PartError::TrailingZeros, line_number: $line['line_number'], text: $line['text']);
                }
                if (preg_match(self::LEADING_ZEROS_PATTERN, $line['text'])) {
                    yield $this->error(PartError::LeadingZeros, line_number: $line['line_number'], text: $line['text']);
                }
            }
            if (Str::doesntStartWith($line['color'], '0x') && !in_array($line['color'], $codes)) {
                yield $this->error(PartError::InvalidLineColor, line_number: $line['line_number'], text: $line['text']);
            }
            switch ($line['linetype']) {
                case '1':
                    if ($line['color'] == '24') {
                        yield $this->error(PartError::InvalidColor24, line_number: $line['line_number'], text: $line['text']);
                    }
                    $matrix = MatrixFactory::create([
                        [$line['a'], $line['b'], $line['c'], $line['x1']],
                        [$line['d'], $line['e'], $line['f'], $line['y1']],
                        [$line['g'], $line['h'], $line['i'], $line['z1']],
                        [0, 0, 0, 1],
                    ]);
                    if ($matrix->isSingular()) {
                        yield $this->error(PartError::RotationMatrixIsSingular, line_number: $line['line_number'], text: $line['text']);
                    }
                    break;
                case '2':
                    if ($line['color'] != '24') {
                        yield $this->error(PartError::InvalidColoredLines, line_number: $line['line_number'], text: $line['text']);
                    }
                    $points = $this->points($line, 2);
                    if ($points[0] == $points[1]) {
                        yield $this->error(PartError::IdenticalPoints, line_number: $line['line_number'], text: $line['text']);
                    }
                    break;
                case '3':
                    if ($line['color'] == '24') {
                        yield $this->error(PartError::InvalidColor24, line_number: $line['line_number'], text: $line['text']);
                    }
                    $points = $this->points($line, 3);
                    if ($points[0] == $points[1] ||
                        $points[1] == $points[2] ||
                        $points[2] == $points[0]
                    ) {
                        yield $this->error(PartError::IdenticalPoints, line_number: $line['line_number'], text: $line['text']);
                        break;
                    }
                    $angle = $this->vector->hasColinearPoints($points);
                    if ($angle !== false) {
                        yield $this->error(PartError::PointsColinear, line_number: $line['line_number'], value: $angle, text: $line['text']);
                    }
                    break;
                case '4':
                    if ($line['color'] == '24') {
                        yield $this->error(PartError::InvalidColor24, line_number: $line['line_number'], text: $line['text']);
                    }
                    $points = $this->points($line, 4);
                    if ($points[0] == $points[1] ||
                        $points[1] == $points[2] ||
                        $points[2] == $points[3] ||
                        $points[3] == $points[0] ||
                        $points[0] == $points[2] ||
                        $points[3] == $points[1]
                    ) {
                        yield $this->error(PartError::IdenticalPoints, line_number: $line['line_number'], text: $line['text']);
                        break;
                    }
                    $angle = $this->vector->hasColinearPoints($points);
                    if ($angle !== false) {
                        yield $this->error(PartError::PointsColinear, line_number: $line['line_number'], value: $angle, text: $line['text']);
                        break;
                    }

                    if (!$this->vector->isConvexQuad($points)) {
                        yield $this->error(PartError::QuadNotConvex, line_number: $line['line_number'], text: $line['text']);
                        break;
                    }

                    $angle = $this->vector->getMaxCoplanarAngle($points);
                    if ($angle > $this->coplanarAngleError) {
                        yield $this->error(PartError::QuadNotCoplanar, line_number: $line['line_number'], value: $angle, text: $line['text']);
                    } elseif ($angle > $this->coplanarAngleWarning) {
                        yield $this->error(PartWarning::WarningNotCoplanar, line_number: $line['line_number'], value: $angle, text: $line['text']);
                    }
                    break;
                case '5':
                    if ($line['color'] != '24') {
                        yield $this->error(PartError::InvalidColoredLines, line_number: $line['line_number'], text: $line['text']);
                    }
                    $points = $this->points($line, 4);
                    if ($points[0] == $points[1] ||
                        $points[2] == $points[3]) {
                        yield $this->error(PartError::IdenticalPoints, line_number: $line['line_number'], text: $line['text']);
                    }
                    break;
            }
        }
    }

    /**
     * The first $count points of a parsed line as [x, y, z] float triples.
     *
     * @param array<string, mixed> $line
     * @return array<int, array{float, float, float}>
     */
    private function points(array $line, int $count): array
    {
        return array_map(
            fn (int $n): array => [(float) $line["x{$n}"], (float) $line["y{$n}"], (float) $line["z{$n}"]],
            range(1, $count),
        );
    }
}
