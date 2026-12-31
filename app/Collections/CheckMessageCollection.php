<?php

namespace App\Collections;

use App\Services\Check\Traits\InteractsWithCheckMessages;
use Illuminate\Database\Eloquent\Collection;

class CheckMessageCollection extends Collection
{
    use InteractsWithCheckMessages;

    public function dismissed(): static
    {
        return $this->where('admin_override', true);
    }

    public function withoutDismissed(): static
    {
        return $this->where('admin_override', false);
    }
}
