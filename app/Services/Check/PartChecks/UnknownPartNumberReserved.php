<?php

namespace App\Services\Check\PartChecks;

use App\Models\Part\Part;
use App\Models\Part\UnknownPartNumber;
use App\Services\Check\BaseCheck;
use App\Services\Check\Enums\PartWarning;
use App\Services\Check\Traits\ParsedPartOnly;
use App\Services\Part\SyncUnknownPartNumber;
use Illuminate\Support\Str;

class UnknownPartNumberReserved extends BaseCheck
{
    use ParsedPartOnly;

    /**
     * Warns when a new part uses a uXXXX number reserved by someone other than its author.
     */
    public function check(): iterable
    {
        $author = $this->part->author();
        $type = $this->part->type();
        if ($author === null || $type === null) {
            return;
        }

        $filename = Str::lower($type->folder() . '/' . basename(str_replace('\\', '/', $this->part->name() ?? '')));
        if (!preg_match(SyncUnknownPartNumber::PATTERN, $filename, $matches)
            || Part::where('filename', $filename)->exists()
        ) {
            return;
        }

        $reservation = UnknownPartNumber::with('user')
            ->where('number', (int) $matches[1])
            ->where('user_id', '!=', $author->id)
            ->first();
        if ($reservation !== null) {
            yield $this->error(PartWarning::WarningUnknownNumberReserved, value: $reservation->name, type: $reservation->user->name);
        }
    }
}
