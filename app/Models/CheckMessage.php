<?php

namespace App\Models;

use App\Casts\CheckItemCast;
use App\Collections\CheckMessageCollection;
use App\Models\Traits\HasPart;
use App\Services\Check\Contracts\CheckItem;
use App\Services\Check\Enums\CheckType;
use App\Services\Check\Traits\RendersCheckMessage;
use Illuminate\Database\Eloquent\Attributes\CollectedBy;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

#[CollectedBy(CheckMessageCollection::class)]
#[Unguarded]
class CheckMessage extends Model
{
    use HasPart;
    use HasFactory;
    use RendersCheckMessage;

    /**
     * admin_override marks a message a user dismissed.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'admin_override' => false,
    ];

    /**
     * @return array{
     *     'check': 'App\\Services\\Check\\Contracts\\CheckItem',
     *     'check_type': 'App\\Services\\Check\\Enums\\CheckType',
     *     'admin_override': 'boolean',
     * }
     */
    public function casts(): array
    {
        return [
            'check' => CheckItemCast::class,
            'check_type' => CheckType::class,
            'admin_override' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $model) {
            $model->check_type = $model->check->type();
        });
    }

    #[Scope]
    protected function dismissed(Builder $query): void
    {
        $query->where('admin_override', true);
    }

    #[Scope]
    protected function withoutDismissed(Builder $query): void
    {
        $query->where('admin_override', false);
    }

    /**
     * The checks that parts currently have messages for, leaving out any that no longer exist.
     *
     * @return array<string, string>
     */
    public static function distinctCheckOptions(): array
    {
        return DB::table('check_messages')
            ->select(['check_type', 'check'])
            ->distinct()
            ->get()
            ->map(fn (object $row): ?CheckItem => CheckType::tryFrom($row->check_type)?->enumClass()::tryFrom($row->check))
            ->filter()
            ->mapWithKeys(fn (CheckItem $check): array => [$check->value => $check->label()])
            ->all();
    }
}
