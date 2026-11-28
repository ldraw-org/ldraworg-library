<?php

namespace App\Rules;

use App\Models\Part\Part;
use App\Services\Part\PartMover;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

/**
 * Checks a part move against the move rules, including when the new name is left blank to only change folder.
 */
class PartMoveIsValid implements ValidationRule
{
    /**
     * Indicates whether the rule should be implicit.
     *
     * @var bool
     */
    public $implicit = true;

    public function __construct(
        protected Part $part,
        protected string $targetFilename,
        protected PartMover $mover,
    ) {
    }

    /**
     * Run the validation rule.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($this->targetFilename === $this->part->filename) {
            $fail('No change detected.');
            return;
        }

        $error = $this->mover->moveError($this->part, $this->targetFilename);
        if ($error !== null) {
            $fail($error);
        }
    }
}
