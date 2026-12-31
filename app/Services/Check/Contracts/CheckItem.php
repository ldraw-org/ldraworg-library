<?php

namespace App\Services\Check\Contracts;

use App\Services\Check\Enums\CheckType;

interface CheckItem extends \BackedEnum
{
    public function type(): CheckType;
    public function isMultiLine(): bool;
    public function multiLineHeader(): ?string;

    /**
     * Whether a user can hide the message on a part it does not apply to.
     */
    public function isDismissable(): bool;

    public function description(): string;
    public function label(): string;
    /**
     * @param array<string, int|string|null> $replace values for the :placeholders in the description
     */
    public function message(array $replace = []): string;

}
