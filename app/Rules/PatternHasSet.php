<?php

namespace App\Rules;

use Illuminate\Translation\PotentiallyTranslatedString;
use App\Enums\PartCategory;
use App\Enums\PartType;
use App\Models\Part\Part;
use App\Services\Check\PartChecker;
use App\Services\Check\PartChecks\PatternHasSetKeyword;
use App\Services\Parser\ParsedPartCollection;
use App\Services\Part\HeaderEdit;
use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Arr;

class PatternHasSet implements DataAwareRule, ValidationRule
{
    /**
     * Indicates whether the rule should be implicit.
     *
     * @var bool
     */
    public $implicit = true;

    protected $data = [];

    public function __construct(protected Part $part)
    {
    }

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
        if (Arr::get($this->data, $attribute, false)) {
            $name = str_replace(['parts/','p/'], '', Arr::get($this->data, 'mountedActions.0.data.filename', ''));
            $type = PartType::tryFrom(Arr::get($this->data, 'mountedActions.0.data.type', ''))?->ldrawString(true) ?? '';
            $category = PartCategory::tryFrom(Arr::get($this->data, 'mountedActions.0.data.category', ''))?->ldrawString() ?? '';
            $keywords = HeaderEdit::withManagedKeywords($this->part, HeaderEdit::parseKeywordInput($value))->implode(', ');
            $text = "0 Test\n" .
                "0 Name: {$name}\n" .
                "{$type}\n" .
                "{$category}\n" .
                "0 !KEYWORDS {$keywords}";
            $p = new ParsedPartCollection($text);
            $errors = app(PartChecker::class)->runSingle(PatternHasSetKeyword::class, $p);
            if ($errors->isNotEmpty()) {
                $fail($errors->first()->message());
            }
        }

    }
}
