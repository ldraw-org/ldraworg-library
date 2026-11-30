<?php

namespace App\Services\Check\Traits;

use App\Services\Check\Adapters\PartModelAdapter;

trait PartOnly
{
    protected function supports(): array
    {
        return [
            PartModelAdapter::class,
        ];
    }
}
