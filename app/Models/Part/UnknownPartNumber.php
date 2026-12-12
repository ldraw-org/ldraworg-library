<?php

namespace App\Models\Part;

use App\Models\Traits\HasParts;
use App\Models\Traits\HasUser;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;

#[Unguarded]
class UnknownPartNumber extends Model
{
    use HasUser;
    use HasParts;

    /**
     * Reservations no part uses that were made over a year ago.
     */
    #[Scope]
    protected function stale(Builder $query): void
    {
        $query->doesntHave('parts')->where('created_at', '<', now()->subYear());
    }

    /**
     * The number as it appears in a filename, e.g. u0245 for 245.
     */
    protected function name(): Attribute
    {
        return Attribute::make(
            get: fn (): string => 'u' . str_pad((string) $this->number, 4, '0', STR_PAD_LEFT),
        );
    }
}
