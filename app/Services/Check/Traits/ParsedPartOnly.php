<?php

namespace App\Services\Check\Traits;

use App\Services\Check\Adapters\ParsedPartAdapter;

trait ParsedPartOnly
{
    protected function supports(): array
    {
        return [
            ParsedPartAdapter::class,
        ];
    }
}
