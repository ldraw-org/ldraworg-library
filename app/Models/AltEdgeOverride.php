<?php

namespace App\Models;

use App\Models\Traits\HasUser;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * An approved LDCfgalt.ldr edge for one colour code, used in place of the edge the rules give.
 * value is the colour's LDConfig VALUE when the edge was approved; user is the approver.
 */
#[Unguarded]
class AltEdgeOverride extends Model
{
    /** @use HasFactory<\Database\Factories\AltEdgeOverrideFactory> */
    use HasFactory;
    use HasUser;

    protected function casts(): array
    {
        return [
            'code' => 'integer',
        ];
    }
}
