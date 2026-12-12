<?php

namespace App\Services\Part;

use App\Models\Part\Part;
use App\Models\Part\UnknownPartNumber;

class SyncUnknownPartNumber
{
    public const string PATTERN = '/^parts\/u([0-9]{4})[^\/]*\.dat$/';

    /**
     * Links the part to the uXXXX number in its filename, reserving the number for the part's author if nobody has,
     * or unlinks it when the filename has none. The caller saves the part.
     */
    public function handle(Part $part): void
    {
        if (!preg_match(self::PATTERN, $part->filename, $matches)) {
            $part->unknown_part_number()->dissociate();
            return;
        }

        $unknownNumber = UnknownPartNumber::createOrFirst(
            ['number' => (int) $matches[1]],
            ['user_id' => $part->user_id]
        );
        $part->unknown_part_number()->associate($unknownNumber);
    }
}
