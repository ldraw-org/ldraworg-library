<?php

namespace App\Services\Check;

use App\Services\Check\Adapters\ParsedPartAdapter;
use App\Services\Check\Adapters\PartModelAdapter;
use App\Services\Check\Contracts\CheckItem;
use App\Services\Check\Contracts\PartDataAdapter;
use InvalidArgumentException;
use UnexpectedValueException;

abstract class BaseCheck
{
    public bool $stopOnError = false;

    protected PartDataAdapter $part;

    /**
     * @return array<class-string<PartDataAdapter>>
     */
    protected function supports(): array
    {
        return [
            PartModelAdapter::class,
            ParsedPartAdapter::class,
        ];
    }

    public function run(PartDataAdapter $part): CheckMessageCollection
    {
        if (! in_array($part::class, $this->supports(), true)) {
            throw new InvalidArgumentException(class_basename(static::class) . ' does not support ' . class_basename($part));
        }

        $this->part = $part;
        $results = new CheckMessageCollection();

        foreach ($this->check() as $result) {
            if (! $result instanceof CheckMessage) {
                throw new UnexpectedValueException(
                    sprintf('%s::check() must yield CheckMessage instances', static::class)
                );
            }

            $results->push($result);
        }

        return $results;
    }

    abstract protected function check(): iterable;

    protected function error(CheckItem $check, ?int $line_number = null, ?string $value = null, ?string $type = null, ?string $text = null): CheckMessage
    {
        return CheckMessage::fromArray(compact('check', 'line_number', 'value', 'type', 'text'));
    }
}
