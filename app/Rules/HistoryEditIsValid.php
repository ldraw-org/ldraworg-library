<?php

namespace App\Rules;

use Illuminate\Translation\PotentiallyTranslatedString;
use App\Models\Part\Part;
use App\Services\Check\PartChecker;
use App\Services\Check\PartChecks\HistoryIsValid;
use App\Services\Check\PartChecks\HistoryUserIsRegistered;
use App\Services\Parser\ParsedPartCollection;
use App\Services\Part\HeaderEdit;
use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Arr;

class HistoryEditIsValid implements ValidationRule, DataAwareRule
{
    /**
     * Indicates whether the rule should be implicit.
     *
     * @var bool
     */
    public $implicit = true;

    protected $data = [];

    public function setData(array $data): static
    {
        $this->data = $data;
        return $this;
    }

    /**
     * Run the validation rule.
     *
     * @param Closure(string, ?string=):PotentiallyTranslatedString $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $value = HeaderEdit::historyLines($value ?? []);
        $part = Part::find(Arr::get($this->data, 'mountedActions.0.data.id'));
        $p = new ParsedPartCollection($value->implode("\n"));
        $checker = app(PartChecker::class);
        $errors = $checker->runSingle(HistoryIsValid::class, $p);
        if ($errors->isNotEmpty()) {
            $fail($errors->first()->message());
            return;
        }
        $errors = $checker->runSingle(HistoryUserIsRegistered::class, $p);
        if ($errors->isNotEmpty()) {
            $fail($errors->first()->message());
            return;
        }
        if (HeaderEdit::partHistoryLines($part)->diff($value)->isNotEmpty() && is_null(Arr::get($this->data, 'mountedActions.0.data.editcomment'))) {
            $fail('partcheck.history.alter')->translate();
        }
    }
}
