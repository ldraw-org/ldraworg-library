<?php

use App\Services\Check\CheckMessage;
use App\Services\Check\CheckMessageCollection;
use App\Services\Check\Enums\PartError;

/**
 * @return list<CheckMessage>
 */
function lineMessages(PartError $check, int $count): array
{
    return array_map(
        fn (int $line): CheckMessage => CheckMessage::fromArray(['check' => $check, 'line_number' => $line, 'text' => "3 16 line {$line}"]),
        range(1, $count),
    );
}

it('keeps the first messages of each check and counts the rest', function () {
    $messages = new CheckMessageCollection([
        ...lineMessages(PartError::DecimalPrecision, 70),
        ...lineMessages(PartError::TrailingZeros, 3),
    ]);

    $capped = $messages->capped();
    $display = $capped->messageArray()->first()['checks']->keyBy(fn (array $item): string => $item['check']->value);

    expect($capped)->toHaveCount(53)
        ->and($capped->first()->line_number)->toBe(1)
        ->and($display[PartError::DecimalPrecision->value]['lines'])->toHaveCount(50)
        ->and($display[PartError::DecimalPrecision->value]['moreLines'])->toBe(20)
        ->and($display[PartError::TrailingZeros->value]['moreLines'])->toBe(0);
});

it('lists at most 50 lines per check for display', function () {
    $display = (new CheckMessageCollection(lineMessages(PartError::DecimalPrecision, 60)))->messageArray()->first()['checks']->first();

    expect($display['lines'])->toHaveCount(50)
        ->and($display['lines'][49])->toBe('Line 50: 3 16 line 50')
        ->and($display['moreLines'])->toBe(10);
});

it('keeps the other checks\' omitted counts when a check is removed', function () {
    $capped = (new CheckMessageCollection([
        ...lineMessages(PartError::DecimalPrecision, 60),
        ...lineMessages(PartError::TrailingZeros, 55),
    ]))->capped()->withoutCheck(PartError::TrailingZeros);

    expect($capped->messageArray()->first()['checks']->pluck('moreLines')->all())->toBe([10]);
});
