<?php

namespace App\Services\Check\PartChecks;

use App\Enums\License;
use App\Enums\PartError;
use App\Services\Check\Contracts\Check;
use App\Services\Parser\ParsedPartCollection;
use Closure;

class LibraryApprovedLicense implements Check
{
    public function check(ParsedPartCollection $part, Closure $message): void
    {
        if (is_null($part->license())) {
            $message(error: PartError::LicenseNotLibraryApproved);
        }
    }
}
